import { Person } from "./Person.js";
import { TestFlow } from "./TestFlow.js";

const RED = "\x1b[31m";
const GREEN = "\x1b[32m";
const YELLOW = "\x1b[33m";
const GREY = "\x1b[90m";
const RESET = "\x1b[0m";

// one run of ./harmony test, keeps track of who did what
export class TestRun {
    // everything that ran, in order
    results = [];
    // things the site did wrong while a task was busy, the task can still pass
    // by what it was, with the task that ran into it first
    problems = new Map();
    // "GET /medals" for everything the browser asked the site for
    requests = new Set();

    #people = new Map();
    // what's running right now, outermost first
    #stack = [];

    // see Runner.js for the options
    constructor(options) {
        this.browser = options.browser;
        this.url = options.url;
        this.local = options.local;
        this.users = options.users;
        this.root = options.root;
        this.folder = options.folder;
        this.storage = options.storage;
        this.php = options.php;
    }

    Person(number) {
        if (!this.#people.has(number)) {
            this.#people.set(number, new Person(number, this.users[number - 1] ?? null));
        }
        return this.#people.get(number);
    }

    async Do(Class, number) {
        if (typeof Class !== "function") {
            throw new Error("Do() and requires take a task or flow, check the import");
        }
        const person = this.Person(number);
        const name = this.#Name(Class, person);
        if (this.#stack.includes(name)) {
            throw new Error(this.#stack.join(" > ") + " > " + name + " goes round in circles");
        }

        const test = new Class();
        test.run = this;
        test.person = person;

        this.#stack.push(name);
        try {
            const missing = await this.#Require(test);
            if (missing !== null) {
                this.#Finish(Class, person, { state: "skipped", reason: missing });
                return null;
            }
            if (test instanceof TestFlow) {
                return await this.#RunFlow(Class, test);
            }
            return await this.#RunTask(Class, test);
        } finally {
            this.#stack.pop();
        }
    }

    // null when everything it needs has passed, otherwise what didn't
    async #Require(test) {
        for (const Class of test.requires) {
            // only tried once, a broken login shouldn't fail 40 times
            if (!test.person.done.has(Class)) {
                await this.Do(Class, test.person.number);
            }
            const done = test.person.done.get(Class);
            if (done.state === "skipped") {
                return done.reason;
            }
            if (done.state === "failed") {
                return Class.name + " failed";
            }
        }
        return null;
    }

    async #RunFlow(Class, test) {
        console.log("\n" + this.#Name(Class, test.person));
        const before = this.#Count("failed");
        try {
            const result = await test.Run();
            let state = "passed";
            if (this.#Count("failed") > before) {
                state = "failed";
            }
            test.person.done.set(Class, { state: state, result: result });
            return result ?? null;
        } catch (e) {
            this.#Finish(Class, test.person, { state: "failed", reason: this.#Message(e) });
            return null;
        }
    }

    async #RunTask(Class, test) {
        const started = Date.now();
        const name = this.#Name(Class, test.person);
        await test.person.Open(this.browser, this.url, (method, path) => {
            this.requests.add(method + " " + path);
        }, (problem) => {
            this.#Problem(problem);
        });

        try {
            const result = await test.Run();
            // so its problems don't end up on the next one
            await test.person.Settle(test.timeout);
            this.#Finish(Class, test.person, { state: "passed", result: result, time: Date.now() - started });
            for (const Undone of test.undoes) {
                test.person.done.delete(Undone);
            }
            return result ?? null;
        } catch (e) {
            let reason = this.#Message(e);
            if (test.step !== null) {
                reason = test.step + ": " + reason;
            }
            const path = this.storage + "/" + name + ".png";
            try {
                reason = reason + " (on " + new URL(test.page.url()).pathname + ")";
                await test.page.screenshot({ path: path });
            } catch {
                // no page to take one of
            }
            this.#Finish(Class, test.person, { state: "failed", reason: reason });
            return null;
        }
    }

    #Finish(Class, person, done) {
        const name = this.#Name(Class, person);
        person.done.set(Class, done);
        this.results.push({ name: name, state: done.state, reason: done.reason });

        if (done.state === "passed") {
            console.log("  " + GREEN + "passed " + RESET + name + GREY + " " + (done.time / 1000).toFixed(1) + "s" + RESET);
        }
        if (done.state === "failed") {
            console.log("  " + RED + "failed " + RESET + name + ", " + done.reason);
        }
        if (done.state === "skipped") {
            console.log("  " + YELLOW + "skipped " + RESET + name + ", " + done.reason);
        }
    }

    #Problem(text) {
        // a missing file is missing on every page, once is enough
        if (!this.problems.has(text)) {
            this.problems.set(text, this.#stack.at(-1));
        }
    }

    #Name(Class, person) {
        if (person.number === 1) {
            return Class.name;
        }
        return Class.name + "-" + person.number;
    }

    #Count(state) {
        return this.results.filter((result) => result.state === state).length;
    }

    // playwright adds a long log, only what was in the way is worth keeping
    #Message(e) {
        const lines = Bun.stripANSI(String(e?.message ?? e)).split("\n");
        const blocked = lines.find((line) => line.includes("intercepts pointer events"));
        if (blocked !== undefined) {
            return "something is in front of it, " + blocked.trim().replace(/^- /, "");
        }
        return lines[0];
    }

    async Harmony(params) {
        if (!this.local) {
            throw new Error("Harmony() only works when the site runs here");
        }
        const process = Bun.spawn([this.php, "harmony", ...params.map(String)], { cwd: this.root, stdout: "pipe", stderr: "pipe" });
        const output = await new Response(process.stdout).text();
        const errors = await new Response(process.stderr).text();
        if (await process.exited !== 0) {
            throw new Error("harmony " + params.join(" ") + " failed: " + (output + errors).trim());
        }
        return output;
    }

    // prints how it went, returns whether all of it was fine
    Summary() {
        const failed = this.results.filter((result) => result.state === "failed");
        console.log("\n" + this.#Count("passed") + " passed, " + failed.length + " failed, " + this.#Count("skipped") + " skipped");
        for (const result of failed) {
            console.log("  " + RED + result.name + RESET + ", " + result.reason);
        }
        if (failed.length > 0) {
            console.log("Screenshots are in storage/tests");
        }

        if (this.problems.size > 0) {
            console.log("\nWent wrong on the way:");
            for (const [problem, name] of this.problems) {
                console.log("  " + RED + problem + RESET + ", during " + name);
            }
        }
        return failed.length === 0 && this.problems.size === 0;
    }

    // routes nothing asked for, as [{ method, path }]
    Untested(routes) {
        const open = new Map();
        for (const route of routes) {
            open.set(route.method + " " + route.path, route);
        }

        // /medals/all is its own route, not a {medal}
        const sorted = [...routes].sort((a, b) => a.path.split("{").length - b.path.split("{").length);
        const patterns = sorted.map((route) => {
            const pattern = route.path.split(/\{[^}]+\}/).map((part) => RegExp.escape(part)).join("[^/]+");
            return { route: route, pattern: new RegExp("^" + pattern + "/?$") };
        });
        for (const request of this.requests) {
            const [method, path] = request.split(" ");
            const match = patterns.find((entry) => entry.route.method === method && entry.pattern.test(path));
            if (match !== undefined) {
                open.delete(match.route.method + " " + match.route.path);
            }
        }
        return [...open.values()];
    }

    async Close() {
        for (const person of this.#people.values()) {
            await person.Close();
        }
    }
}
