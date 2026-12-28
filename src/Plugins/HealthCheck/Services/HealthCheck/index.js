import { readFile, stat, writeFile } from "node:fs/promises";
import { Discord, Service } from "tirian-services";

// how long something has to be down before anyone is told, deploys restart every service
const GRACE_MS = 30000;
// the runner writes every 5 seconds
const SEEN_SECONDS = 20;
// cron is meant to run every minute
const CRON_SECONDS = 180;
// cron:fast writes every second
const FAST_CRON_SECONDS = 20;
const HOMEPAGE_EVERY_MS = 60000;

// systemd brings a crashing service back so fast that it always looks alive
const RESTARTS = 4;
const RESTARTS_MS = 10 * 60 * 1000;

function Ago(ms) {
    const minutes = Math.round(ms / 60000);
    if (minutes < 1) {
        return Math.round(ms / 1000) + " seconds";
    }
    if (minutes === 1) {
        return "1 minute";
    }
    if (minutes < 120) {
        return minutes + " minutes";
    }
    return Math.round(minutes / 60) + " hours";
}

async function ReadJson(file) {
    try {
        return JSON.parse(await readFile(file, "utf8"));
    } catch {
        return null;
    }
}

async function Exists(file) {
    try {
        await stat(file);
        return true;
    } catch {
        return false;
    }
}

export default class HealthCheck extends Service {
    interval = 10000;

    #discord = null;
    // name => { since, told, problem }, kept in a file so a restart doesn't repeat alerts
    #down = {};
    // service or fast cron => { last, times }
    #starts = {};
    #homepage = { problem: null, checkedAt: 0 };

    async Start() {
        if (this.config.HEALTH_WEBHOOK) {
            this.#discord = new Discord(this.config.HEALTH_WEBHOOK);
        } else {
            this.Log("No HEALTH_WEBHOOK, problems are only printed here");
        }
        this.#down = await ReadJson(this.StoragePath("health.json")) ?? {};
    }

    async Tick() {
        const problems = {};
        for (const name of this.services) {
            // cron watches this one, see HealthCheck.php
            if (name !== this.name) {
                problems[name] = await this.ServiceProblem(name);
            }
        }
        problems["Cron"] = await this.CronProblem();
        problems["Fast cron"] = await this.FastCronProblem();
        problems["Database"] = await this.DatabaseProblem();
        problems["Homepage"] = await this.HomepageProblem();

        for (const name in problems) {
            if (problems[name] !== null) {
                await this.Down(name, problems[name]);
            }
        }
        for (const name in this.#down) {
            // undefined when a service was removed
            if (problems[name] === null || problems[name] === undefined) {
                await this.Up(name);
            }
        }
        await writeFile(this.StoragePath("health.json"), JSON.stringify(this.#down));
    }

    async Down(name, problem) {
        if (this.#down[name] === undefined) {
            this.#down[name] = { since: Date.now(), told: false, problem: problem };
        }
        const down = this.#down[name];
        down.problem = problem;

        if (down.told === false && Date.now() - down.since >= GRACE_MS) {
            this.Log(name + ": " + problem);
            down.told = await this.Tell(name + " has a problem", problem, 0xe5484d);
        }
    }

    async Up(name) {
        const down = this.#down[name];
        if (down.told) {
            this.Log(name + " is back");
            const told = await this.Tell(name + " is back", "It was down for " + Ago(Date.now() - down.since) + ".\nThe problem was: " + down.problem, 0x46a758);
            if (told === false) {
                return;
            }
        }
        delete this.#down[name];
    }

    // false means try again next tick
    async Tell(title, text, color) {
        if (this.#discord === null) {
            return true;
        }
        await this.#discord.Wait();
        const embed = { title: this.site + ": " + title, description: text.slice(0, 2000), color: color };
        return await this.#discord.Send(embed) !== null;
    }

    async ServiceProblem(name) {
        const status = await ReadJson(this.StoragePath("services/" + name + ".json"));
        if (status === null) {
            return "The service isn't running.";
        }

        const age = Date.now() / 1000 - status.seen;
        if (age > SEEN_SECONDS) {
            return "The service stopped without saying anything.";
        }

        if (this.KeepsRestarting(name, status.started)) {
            return "The service keeps crashing and starting again.";
        }

        return status.problem ?? null;
    }

    // start is anything that's different every time it starts
    KeepsRestarting(name, start) {
        if (this.#starts[name] === undefined) {
            this.#starts[name] = { last: start, times: [] };
        }
        const starts = this.#starts[name];
        if (starts.last !== start) {
            starts.last = start;
            starts.times.push(Date.now());
        }
        starts.times = starts.times.filter((time) => Date.now() - time < RESTARTS_MS);
        return starts.times.length >= RESTARTS;
    }

    async CronProblem() {
        const file = this.StoragePath("tasks/cron");
        let info = null;
        let pid = "";
        try {
            info = await stat(file);
            pid = (await readFile(file, "utf8")).trim();
        } catch {
            // this site doesn't use cron
            return null;
        }

        // a long task keeps the same cron run going, that's fine
        if (pid !== "" && await Exists("/proc/" + pid)) {
            return null;
        }
        const age = Date.now() - info.mtimeMs;
        if (age > CRON_SECONDS * 1000) {
            return "Cron stopped running, no scheduled task will start.";
        }
        return null;
    }

    async FastCronProblem() {
        const file = this.StoragePath("tasks/cron-fast");
        let info = null;
        let pid = "";
        try {
            info = await stat(file);
            pid = (await readFile(file, "utf8")).trim();
        } catch {
            // nothing runs it in dev
            if (this.fastTasks.length === 0 || this.config.DEV) {
                return null;
            }
            return "Fast cron was never set up, so these tasks never run: " + this.fastTasks.join(", ") + ". harmony services:units prints the service to add.";
        }

        if (pid !== "") {
            if (this.KeepsRestarting("Fast cron", pid)) {
                return "Fast cron keeps crashing and starting again.";
            }
            // the pid stays in the file when it dies, something else can have it by now
            try {
                const command = await readFile("/proc/" + pid + "/cmdline", "utf8");
                if (command.includes("cron:fast")) {
                    return null;
                }
            } catch {
            }
        }
        if (Date.now() - info.mtimeMs > FAST_CRON_SECONDS * 1000) {
            return "Fast cron stopped running, tasks that run more than once a minute won't start.";
        }
        return null;
    }

    async DatabaseProblem() {
        if (this.config.DB_HOST === "") {
            return null;
        }
        const query = this.Db()`SELECT 1`.then(() => null, (e) => "The database can't be reached: " + e.message);
        const timeout = Bun.sleep(8000).then(() => "The database didn't answer within 8 seconds.");
        return await Promise.race([query, timeout]);
    }

    async HomepageProblem() {
        if (this.config.URL === "" || await Exists(this.StoragePath("maintenance"))) {
            return null;
        }
        // checked every time while it's down
        if (this.#homepage.problem === null && Date.now() - this.#homepage.checkedAt < HOMEPAGE_EVERY_MS) {
            return null;
        }

        let problem = null;
        try {
            const response = await fetch(this.config.URL, {
                // so analytics don't count it as a visitor
                headers: { "User-Agent": "TirianHealthBot" },
                signal: AbortSignal.timeout(15000),
            });
            await response.body?.cancel();
            // cloudflare can answer a bot with a 403, only real failures count
            if (response.status >= 500) {
                problem = "The homepage answers with error " + response.status + ".";
            }
        } catch (e) {
            problem = "The homepage doesn't load: " + e.message;
        }
        this.#homepage = { problem: problem, checkedAt: Date.now() };
        return problem;
    }
}
