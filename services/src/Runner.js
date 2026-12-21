import { stat } from "node:fs/promises";

// harmony starts one of these per service: bun Runner.js <service folder>
// config comes from php in TIRIAN_CONFIG, so .env is only ever read in one place

const folder = process.argv[2];
const name = process.env.TIRIAN_SERVICE;
const root = process.env.TIRIAN_ROOT;
const config = JSON.parse(process.env.TIRIAN_CONFIG);

// deploys touch this, services exit and systemd starts them on the new code
const RESTART_MARKER = root + "/storage/services.restart";
const RESTART_CHECK_MS = 5000;

const module = await import(folder + "/index.js");
if (typeof module.default !== "function") {
    throw new Error("Service " + name + " has to default export a class extending Service");
}

const service = new module.default();
service.name = name;
service.root = root;
service.config = config;

let stopping = false;

async function Stop(code) {
    if (stopping) {
        return;
    }
    stopping = true;
    try {
        await service.Stop();
        await service.Close();
    } catch (e) {
        service.Error("Stop failed: " + (e.stack ?? e));
        code = 1;
    }
    process.exit(code);
}

process.on("SIGTERM", function () {
    Stop(0);
});
process.on("SIGINT", function () {
    Stop(0);
});

async function MarkerTime() {
    try {
        const info = await stat(RESTART_MARKER);
        return info.mtimeMs;
    } catch {
        return 0;
    }
}

const startedMarker = await MarkerTime();
setInterval(async function () {
    if (await MarkerTime() !== startedMarker) {
        service.Log("New deploy, restarting");
        Stop(0);
    }
}, RESTART_CHECK_MS);

await service.Start();
service.Log("Started");

// ticks never overlap, a slow one just delays the next
async function Loop() {
    while (!stopping) {
        try {
            await service.Tick();
        } catch (e) {
            service.Error("Tick failed: " + (e.stack ?? e));
        }
        await Bun.sleep(service.interval);
    }
}

if (service.interval !== null) {
    Loop();
}
