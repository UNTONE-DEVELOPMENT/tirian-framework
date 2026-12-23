import { readFile, rename, stat, unlink } from "node:fs/promises";
import { Discord, Service } from "tirian-services";
import { SourceMaps } from "./SourceMaps.js";

const HOUR = 60 * 60;
const DAY = 24 * HOUR;

// a loop can throw thousands of times a second, only this many of them get a row each time
const EVENTS_PER_READ = 5;
const KEEP_EVENTS = 50;
const KEEP_EVENTS_DAYS = 30;
// seconds between count updates on one message
const EDIT_EVERY = 15;

const KINDS = { php: "PHP", js: "JavaScript", task: "Task", service: "Service" };
const COLOURS = { open: 0xe5484d, resolved: 0x46a758, ignored: 0x6f6f77 };

function Now() {
    return Math.floor(Date.now() / 1000);
}

function Text(value, limit) {
    if (value === undefined || value === null) {
        return "";
    }
    return String(value).slice(0, limit);
}

// saves what php, browsers and other services put in storage/errors/queue.ndjson
export default class ErrorCollector extends Service {
    interval = 1000;

    #maps = null;
    #discord = null;
    #prunedAt = 0;

    async Start() {
        this.#maps = new SourceMaps(this.root);
        if (this.config.ERRORS_WEBHOOK) {
            this.#discord = new Discord(this.config.ERRORS_WEBHOOK);
        } else {
            this.Log("No ERRORS_WEBHOOK, nothing goes to discord");
        }
    }

    async Tick() {
        await this.ReadQueue();
        if (this.#discord !== null && this.#discord.Ready()) {
            await this.Notify();
        }
        if (Now() - this.#prunedAt > HOUR) {
            this.#prunedAt = Now();
            await this.Prune();
        }
    }

    // the queue is moved away first and read a tick later, by then nothing is still writing to it
    async ReadQueue() {
        const queue = this.StoragePath("errors/queue.ndjson");
        const reading = this.StoragePath("errors/reading.ndjson");

        try {
            await stat(reading);
        } catch {
            try {
                await rename(queue, reading);
            } catch (e) {
                // no queue means no errors
                if (e.code !== "ENOENT") {
                    throw e;
                }
            }
            return;
        }

        const groups = new Map();
        for (const line of (await readFile(reading, "utf8")).split("\n")) {
            let record = null;
            try {
                record = JSON.parse(line);
            } catch {
                continue;
            }
            const error = await this.Read(record);
            if (groups.has(error.hash) === false) {
                groups.set(error.hash, { error: error, times: 0, events: [] });
            }
            const group = groups.get(error.hash);
            group.times++;
            group.lastSeen = error.seen;
            if (group.events.length < EVENTS_PER_READ) {
                group.events.push(error);
            }
        }

        // all or nothing, if it fails the same file is read again
        await this.Db().begin(async (db) => {
            for (const group of groups.values()) {
                await this.Save(db, group);
            }
        });
        await unlink(reading);
    }

    async Read(record) {
        const error = {
            kind: Text(record.kind, 16),
            type: Text(record.type, 255),
            message: Text(record.message, 5000),
            file: Text(record.file, 500),
            line: Number(record.line ?? 0),
            trace: Text(record.trace, 60000),
            url: Text(record.url, 500),
            method: Text(record.method, 16),
            userAgent: Text(record.userAgent, 500),
            user: null,
            seen: Number(record.time ?? Now()),
        };
        if (record.user !== undefined && record.user !== null) {
            error.user = Text(record.user, 64);
        }

        if (error.kind === "js") {
            error.trace = await this.#maps.Trace(error.trace);

            // promise errors have no source of their own, the first line of the stack is close enough
            let source = await this.#maps.Trace(Text(record.source, 500));
            if (source === "") {
                const frame = error.trace.match(/[^\s()@]+:\d+:\d+/);
                if (frame !== null) {
                    source = frame[0];
                }
            }
            const place = source.match(/^(.*?)(?:\?.*?)?:(\d+):(\d+)$/);
            if (place !== null) {
                error.file = Text(place[1], 500);
                error.line = Math.min(Number(place[2]), 1000000000);
            }
        }

        // ids and such change every time, the line number moves with every edit
        const message = error.message.replace(/\d+/g, "N");
        const parts = [error.kind, error.type, message, error.file];
        error.hash = new Bun.CryptoHasher("sha256").update(parts.join("\n")).digest("hex");
        return error;
    }

    async Save(db, group) {
        const error = group.error;
        const [existing] = await db`SELECT ID, Status, Last_Seen FROM Tirian_Errors WHERE Hash = ${error.hash} FOR UPDATE`;

        let id = null;
        if (existing === undefined) {
            await db`INSERT INTO Tirian_Errors (Hash, Kind, Type, Message, File, Line, Times, First_Seen, Last_Seen)
                VALUES (${error.hash}, ${error.kind}, ${error.type}, ${error.message}, ${error.file}, ${error.line},
                    ${group.times}, ${error.seen}, ${group.lastSeen})`;
            const [created] = await db`SELECT ID FROM Tirian_Errors WHERE Hash = ${error.hash}`;
            id = created.ID;
        } else {
            id = existing.ID;
            await db`UPDATE Tirian_Errors SET Times = Times + ${group.times}, Last_Seen = ${group.lastSeen},
                Message = ${error.message}, Line = ${error.line} WHERE ID = ${id}`;

            // a new message instead of an edit nobody would notice
            const quiet = existing.Status === "open" && group.lastSeen - existing.Last_Seen > DAY;
            if (existing.Status === "resolved" || quiet) {
                await db`UPDATE Tirian_Errors SET Status = 'open', Returned = 1, Message_ID = NULL WHERE ID = ${id}`;
            }
        }

        for (const event of group.events) {
            await db`INSERT INTO Tirian_Error_Events (Error_ID, Seen, URL, Method, User_ID, User_Agent, Trace)
                VALUES (${id}, ${event.seen}, ${event.url}, ${event.method}, ${event.user}, ${event.userAgent}, ${event.trace})`;
        }
    }

    // one request at a time, new errors go before updates to old ones
    async Notify() {
        // the hour is so a webhook added later doesn't post everything from before it
        const [fresh] = await this.Db()`SELECT * FROM Tirian_Errors
            WHERE Status = 'open' AND Message_ID IS NULL AND Last_Seen > ${Now() - HOUR} ORDER BY Last_Seen LIMIT 1`;
        if (fresh !== undefined) {
            const message = await this.#discord.Send(await this.Embed(fresh));
            if (message !== null) {
                await this.Notified(fresh, message);
            }
            return;
        }

        const [changed] = await this.Db()`SELECT * FROM Tirian_Errors
            WHERE Message_ID IS NOT NULL AND Message_ID != '' AND (
                Notified_Status != Status
                OR (Status = 'open' AND Times > Notified_Times AND Notified_At < ${Now() - EDIT_EVERY})
            ) ORDER BY Notified_At LIMIT 1`;
        if (changed !== undefined) {
            const message = await this.#discord.Edit(changed.Message_ID, await this.Embed(changed));
            if (message === "") {
                // someone deleted it, it gets a new one
                await this.Db()`UPDATE Tirian_Errors SET Message_ID = NULL WHERE ID = ${changed.ID}`;
            } else if (message !== null) {
                await this.Notified(changed, message);
            }
        }
    }

    // an empty message id means discord won't take it, so it isn't tried again
    async Notified(error, message) {
        await this.Db()`UPDATE Tirian_Errors SET Message_ID = ${message}, Notified_Times = ${error.Times},
            Notified_Status = ${error.Status}, Notified_At = ${Now()} WHERE ID = ${error.ID}`;
    }

    async Embed(error) {
        const [event] = await this.Db()`SELECT * FROM Tirian_Error_Events WHERE Error_ID = ${error.ID} ORDER BY ID DESC LIMIT 1`;

        let title = KINDS[error.Kind] + ": " + error.Type;
        if (error.Status !== "open") {
            title = "[" + error.Status + "] " + title;
        } else if (error.Returned) {
            title = "[came back] " + title;
        }

        const fields = [];
        if (error.File !== "") {
            fields.push({ name: "Where", value: Discord.Code(error.File + ":" + error.Line, 1000) });
        }
        if (event !== undefined && event.URL !== "") {
            fields.push({ name: "Last seen on", value: Discord.Code(event.Method + " " + event.URL, 1000) });
        }
        if (event !== undefined && event.User_ID !== null) {
            fields.push({ name: "User", value: Discord.Code(event.User_ID, 100), inline: true });
        }
        fields.push({ name: "Times", value: String(error.Times), inline: true });
        fields.push({ name: "First seen", value: "<t:" + error.First_Seen + ":R>", inline: true });
        fields.push({ name: "Last seen", value: "<t:" + error.Last_Seen + ":R>", inline: true });

        const embed = {
            title: title.slice(0, 250),
            description: Discord.Code(error.Message, 1500),
            color: COLOURS[error.Status],
            fields: fields,
        };
        if (this.plugins.includes("admin") && this.config.URL !== "") {
            embed.url = this.config.URL.replace(/\/+$/, "") + "/tirian/admin/errors?id=" + error.ID;
        }
        return embed;
    }

    async Prune() {
        await this.Db()`DELETE FROM Tirian_Error_Events WHERE Seen < ${Now() - KEEP_EVENTS_DAYS * DAY}`;

        const crowded = await this.Db()`SELECT Error_ID FROM Tirian_Error_Events GROUP BY Error_ID HAVING COUNT(*) > ${KEEP_EVENTS}`;
        for (const row of crowded) {
            const [oldest] = await this.Db()`SELECT ID FROM Tirian_Error_Events WHERE Error_ID = ${row.Error_ID}
                ORDER BY ID DESC LIMIT 1 OFFSET ${KEEP_EVENTS - 1}`;
            await this.Db()`DELETE FROM Tirian_Error_Events WHERE Error_ID = ${row.Error_ID} AND ID < ${oldest.ID}`;
        }

        // finished with and nothing left to show for it
        await this.Db()`DELETE FROM Tirian_Errors WHERE Status = 'resolved' AND Last_Seen < ${Now() - 90 * DAY}`;
        await this.#maps.Prune();
    }
}
