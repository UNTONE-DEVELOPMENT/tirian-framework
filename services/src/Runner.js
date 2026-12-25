import { mkdir, stat, unlink, writeFile } from "node:fs/promises";

// harmony starts one of these per service: bun Runner.js <service folder>
// config comes from php in TIRIAN_CONFIG, so .env is only ever read in one place

const folder = process.argv[2];
const name = process.env.TIRIAN_SERVICE;
const root = process.env.TIRIAN_ROOT;
const config = JSON.parse(process.env.TIRIAN_CONFIG);

// deploys touch this, services exit and harmony service all starts them on the new code
const RESTART_MARKER = root + "/storage/services.restart";
// the admin restarts one service at a time with this one
const OWN_RESTART_MARKER = root + "/storage/services/" + name + ".restart";
const RESTART_CHECK_MS = 5000;

// php reads this to know the service is alive, see ServiceStatus.php
const STATUS_FILE = root + "/storage/services/" + name + ".json";
// php sends messages here, see Services.php
const SOCKET = root + "/storage/services/" + name + ".sock";

const module = await import(folder + "/index.js");
if (typeof module.default !== "function") {
    throw new Error("Service " + name + " has to default export a class extending Service");
}

// the same copy the service imports, a linked framework can have two paths
const { Messages } = await import(Bun.resolveSync("tirian-services", folder));

const service = new module.default();
service.name = name;
service.root = root;
service.config = config;
service.site = process.env.TIRIAN_SITE;
service.services = JSON.parse(process.env.TIRIAN_SERVICES);
service.plugins = JSON.parse(process.env.TIRIAN_PLUGINS);
service.fastTasks = JSON.parse(process.env.TIRIAN_FAST_TASKS);

let stopping = false;

async function Stop(code) {
    if (stopping) {
        return;
    }
    stopping = true;
    try {
        await Messages.Close();
        await service.Stop();
        await service.Close();
    } catch (e) {
        service.Error("Stop failed: " + (e.stack ?? e));
        code = 1;
    }
    try {
        await unlink(STATUS_FILE);
    } catch {
    }
    process.exit(code);
}

process.on("SIGTERM", function () {
    Stop(0);
});
process.on("SIGINT", function () {
    Stop(0);
});

// the status file stays, so HealthCheck sees that nobody stopped it on purpose
function Crash(e) {
    service.Error("Crashed: " + (e?.stack ?? e));
    process.exit(1);
}

process.on("uncaughtException", Crash);
process.on("unhandledRejection", Crash);

async function MarkerTime(file) {
    try {
        const info = await stat(file);
        return info.mtimeMs;
    } catch {
        return 0;
    }
}

const started = Math.floor(Date.now() / 1000);

let tickStarted = null;

async function Problem() {
    if (tickStarted !== null && Date.now() - tickStarted > service.stuckAfter) {
        return "It's been stuck on the same thing for " + Math.round((Date.now() - tickStarted) / 60000) + " minutes.";
    }

    const timeout = Bun.sleep(4000).then(function () {
        return "Its own check didn't finish.";
    });
    try {
        const problem = await Promise.race([service.Check(), timeout]);
        if (typeof problem === "string" && problem !== "") {
            return problem;
        }
        return null;
    } catch (e) {
        return "Its own check failed: " + e.message;
    }
}

async function WriteStatus() {
    const problem = await Problem();
    if (stopping) {
        return;
    }
    const status = { pid: process.pid, started: started, seen: Math.floor(Date.now() / 1000), problem: problem };
    try {
        await writeFile(STATUS_FILE, JSON.stringify(status));
    } catch (e) {
        service.Error("Could not write " + STATUS_FILE + ": " + e.message);
    }
}

const startedMarker = await MarkerTime(RESTART_MARKER);
const startedOwnMarker = await MarkerTime(OWN_RESTART_MARKER);
setInterval(async function () {
    if (await MarkerTime(RESTART_MARKER) !== startedMarker) {
        service.Log("New deploy, restarting");
        Stop(0);
        return;
    }
    if (await MarkerTime(OWN_RESTART_MARKER) !== startedOwnMarker) {
        service.Log("Restart asked for, restarting");
        Stop(0);
        return;
    }
    await WriteStatus();
}, RESTART_CHECK_MS);

try {
    await service.Start();
} catch (e) {
    Crash(e);
}
await mkdir(root + "/storage/services", { recursive: true });
try {
    await Messages.Listen(service, SOCKET);
} catch (e) {
    Crash(e);
}
await WriteStatus();
service.Log("Started");

// ticks never overlap, a slow one just delays the next
async function Loop() {
    while (!stopping) {
        tickStarted = Date.now();
        try {
            await service.Tick();
        } catch (e) {
            service.Error("Tick failed: " + (e.stack ?? e));
        }
        tickStarted = null;
        await Bun.sleep(service.interval);
    }
}

if (service.interval !== null) {
    Loop();
}
