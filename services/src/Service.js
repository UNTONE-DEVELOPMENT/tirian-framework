import { SQL, S3Client } from "bun";

// services live in site/Services/<Name>/index.js and default export a class extending this
export class Service {
    // ms between Tick() calls, null for services that only use Start() (websockets, bots)
    interval = null;

    // filled in by the runner before Start()
    name = "";
    root = "";
    config = {};

    #db = null;
    #s3 = null;

    async Start() {
    }

    async Tick() {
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

    // the site's bucket, needs the S3 plugin on
    S3() {
        if (this.#s3 === null) {
            if (this.config.S3_BUCKET === undefined) {
                throw new Error("S3 plugin not enabled, call $app->Enable(S3::class) in boot");
            }
            this.#s3 = new S3Client({
                bucket: this.config.S3_BUCKET,
                endpoint: this.config.S3_ENDPOINT,
                accessKeyId: this.config.S3_ACCESS_KEY_ID,
                secretAccessKey: this.config.S3_ACCESS_KEY_SECRET,
                region: this.config.S3_REGION,
            });
        }
        return this.#s3;
    }

    StoragePath(path = "") {
        let full = this.root + "/storage";
        if (path !== "") {
            full = full + "/" + path;
        }
        return full;
    }

    Log(text) {
        const tag = ("[" + this.name + "]").padStart(20, " ");
        console.log(this.#Color() + tag + "\x1b[0m " + text);
    }

    Error(text) {
        const tag = ("[" + this.name + "]").padStart(20, " ");
        console.error(this.#Color() + tag + "\x1b[0m \x1b[31m" + text + "\x1b[0m");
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
