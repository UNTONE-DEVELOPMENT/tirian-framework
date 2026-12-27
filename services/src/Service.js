import { SQL, S3Client } from "bun";
import { appendFileSync, chmodSync, existsSync, mkdirSync } from "node:fs";

// services live in site/Services/<Name>/index.js and default export a class extending this
export class Service {
    // ms between Tick() calls, null for services that only use Start() (websockets, bots)
    interval = null;
    // a Tick() that takes longer than this counts as stuck
    stuckAfter = 10 * 60 * 1000;

    // filled in by the runner before Start()
    name = "";
    root = "";
    config = {};
    // the site's name, and the names of its enabled plugins and services
    site = "";
    plugins = [];
    services = [];
    // names of the tasks cron:fast has to run
    fastTasks = [];

    #db = null;
    #s3 = new Map();
    #skipped = new Set();

    async Start() {
    }

    async Tick() {
    }

    // return what's wrong as text, null when all is well. runs every few seconds, the admin and HealthCheck show it
    // a bot that lost its connection still looks alive from the outside, so only the service itself can tell
    async Check() {
        return null;
    }

    // clean up before the process exits, the runner waits for it
    async Stop() {
    }

    // the site's mysql database, connects on first use
    Db() {
        if (this.#db === null) {
            this.#db = new SQL({
                adapter: "mysql",
                hostname: this.config.DB_HOST,
                username: this.config.DB_USER,
                password: this.config.DB_PASS,
                database: this.config.DB_NAME,
            });
        }
        return this.#db;
    }

    // the site's bucket, or one from the plugin's 'buckets' option by name. needs the S3 plugin on
    S3(bucket = null) {
        if (!this.#s3.has(bucket)) {
            let prefix = "S3_";
            if (bucket !== null) {
                prefix = "S3_" + bucket.toUpperCase() + "_";
            }
            if (this.config[prefix + "BUCKET"] === undefined) {
                throw new Error("No " + prefix + "BUCKET, enable the S3 plugin in boot and set its keys in .env");
            }

            // extra buckets use the main one's value for anything they leave empty, same as php
            const setting = (name) => this.config[prefix + name] || this.config["S3_" + name];
            this.#s3.set(bucket, new S3Client({
                bucket: setting("BUCKET"),
                endpoint: setting("ENDPOINT"),
                accessKeyId: setting("ACCESS_KEY_ID"),
                secretAccessKey: setting("ACCESS_KEY_SECRET"),
                region: setting("REGION"),
            }));
        }
        return this.#s3.get(bucket);
    }

    // a mysql named lock. it belongs to one connection, callback gets that one
    // false if someone else has it for longer than seconds
    async WithLock(name, seconds, callback) {
        const connection = await this.Db().reserve();
        try {
            const [lock] = await connection`SELECT GET_LOCK(${name}, ${seconds}) AS Got`;
            if (lock.Got != 1) {
                return false;
            }
            try {
                await callback(connection);
            } finally {
                await connection`SELECT RELEASE_LOCK(${name})`;
            }
            return true;
        } finally {
            connection.release();
        }
    }

    // the site's url without a slash at the end
    SiteUrl() {
        return this.config.URL.replace(/\/+$/, "");
    }

    StoragePath(path = "") {
        let full = this.root + "/storage";
        if (path !== "") {
            full = full + "/" + path;
        }
        return full;
    }

    // same as Skip() in php, true (and logged) when any of these config keys is empty
    Skip(what, names) {
        const empty = [];
        for (const name of names) {
            const value = this.config[name];
            if (value === undefined || value === null || value === "" || (Array.isArray(value) && value.length === 0)) {
                empty.push(name);
            }
        }
        if (empty.length === 0) {
            return false;
        }

        const message = "Skipped " + what + ", not set: " + empty.join(", ");
        if (!this.#skipped.has(message)) {
            this.#skipped.add(message);
            this.Log(message);
        }
        return true;
    }

    Log(text) {
        const tag = ("[" + this.name + "]").padStart(20, " ");
        console.log(this.#Color() + tag + "\x1b[0m " + text);
    }

    Error(text) {
        const tag = ("[" + this.name + "]").padStart(20, " ");
        console.error(this.#Color() + tag + "\x1b[0m \x1b[31m" + text + "\x1b[0m");
        this.#Report(String(text));
    }

    // same queue file as ErrorCollector.php, its own errors would only go round in circles
    #Report(text) {
        if (this.plugins.includes("errorcollector") === false || this.name === "ErrorCollector") {
            return;
        }

        const record = {
            kind: "service",
            type: this.name,
            message: text.split("\n")[0],
            trace: text,
            time: Math.floor(Date.now() / 1000),
        };
        const folder = this.StoragePath("errors");
        const file = folder + "/queue.ndjson";
        try {
            if (existsSync(folder) === false) {
                mkdirSync(folder, { recursive: true });
                chmodSync(folder, 0o777);
            }
            const created = existsSync(file) === false;
            // sync, the process may be about to exit
            appendFileSync(file, JSON.stringify(record) + "\n");
            if (created) {
                chmodSync(file, 0o666);
            }
        } catch (e) {
            console.error("Could not report an error: " + e.message);
        }
    }

    // same colour as the php side gives a task of the same name
    #Color() {
        let code = Bun.hash.crc32(this.name) % 256;
        return "\x1b[38;5;" + code + "m";
    }

    async Close() {
        if (this.#db !== null) {
            await this.#db.close();
            this.#db = null;
        }
    }
}
