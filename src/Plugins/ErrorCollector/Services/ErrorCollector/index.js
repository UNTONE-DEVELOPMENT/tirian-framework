import { readFile, rename, stat, unlink } from "node:fs/promises";
import { isBot } from "isbot";
import { Discord, Service } from "tirian-services";
import { SourceMaps } from "./SourceMaps.js";

const HOUR = 60 * 60;
const DAY = 24 * HOUR;

// every one gets a row, this is only so something stuck in a loop can't fill the database
const EVENTS_PER_DAY = 100000;
const KEEP_EVENTS_DAYS = 365;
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
    // hash => rows saved since #countedFrom
    #saved = new Map();
    #countedFrom = 0;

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
                groups.set(error.hash, { error: error, events: [] });
            }
            const group = groups.get(error.hash);
            group.lastSeen = error.seen;
            group.events.push(error);
        }

        if (Now() - this.#countedFrom > DAY) {
            this.#countedFrom = Now();
            this.#saved.clear();
        }

        // all or nothing, if it fails the same file is read again
        await this.Db().begin(async (db) => {
            for (const group of groups.values()) {
                await this.Save(db, group);
            }
        });
        for (const [hash, group] of groups) {
            this.#saved.set(hash, (this.#saved.get(hash) ?? 0) + group.events.length);
        }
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
            bot: isBot(Text(record.userAgent, 500)),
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
        const people = group.events.filter((event) => event.bot === false);
        const [existing] = await db`SELECT ID, Status FROM Tirian_Errors WHERE Hash = ${error.hash} FOR UPDATE`;

        let id = null;
        if (existing === undefined) {
            await db`INSERT INTO Tirian_Errors (Hash, Kind, Type, Message, File, Line, First_Seen, Last_Seen)
                VALUES (${error.hash}, ${error.kind}, ${error.type}, ${error.message}, ${error.file}, ${error.line},
                    ${error.seen}, ${group.lastSeen})`;
            const [created] = await db`SELECT ID FROM Tirian_Errors WHERE Hash = ${error.hash}`;
            id = created.ID;
        } else {
            id = existing.ID;
            await db`UPDATE Tirian_Errors SET Last_Seen = ${group.lastSeen},
                Message = ${error.message}, Line = ${error.line} WHERE ID = ${id}`;

            // a new message instead of an edit nobody would notice, bots don't bring anything back
            if (people.length > 0) {
                const [last] = await db`SELECT MAX(Seen) AS Seen FROM Tirian_Error_Events WHERE Error_ID = ${id} AND Is_Bot = 0`;
                const quiet = existing.Status === "open" && last.Seen !== null && people.at(-1).seen - Number(last.Seen) > DAY;
                if (existing.Status === "resolved" || quiet) {
                    await db`UPDATE Tirian_Errors SET Status = 'open', Returned = 1, Message_ID = NULL WHERE ID = ${id}`;
                }
            }
        }

        const room = Math.max(EVENTS_PER_DAY - (this.#saved.get(error.hash) ?? 0), 0);
        const traces = new Map();
        for (const event of group.events.slice(0, room)) {
            if (traces.has(event.trace) === false) {
                traces.set(event.trace, await this.SaveTrace(db, event.trace));
            }
            await db`INSERT INTO Tirian_Error_Events (Error_ID, Seen, URL, Method, User_ID, User_Agent, Is_Bot, Trace_ID)
                VALUES (${id}, ${event.seen}, ${event.url}, ${event.method}, ${event.user}, ${event.userAgent},
                    ${Number(event.bot)}, ${traces.get(event.trace)})`;
        }
    }

    async SaveTrace(db, trace) {
        const hash = new Bun.CryptoHasher("sha256").update(trace).digest("hex");
        const [existing] = await db`SELECT ID FROM Tirian_Error_Traces WHERE Hash = ${hash}`;
        if (existing !== undefined) {
            return existing.ID;
        }
        await db`INSERT INTO Tirian_Error_Traces (Hash, Trace) VALUES (${hash}, ${trace})`;
        const [created] = await db`SELECT ID FROM Tirian_Error_Traces WHERE Hash = ${hash}`;
        return created.ID;
    }

    // one request at a time, new errors go before updates to old ones
    // ones only bots had stay out of discord
    async Notify() {
        // the hour is so a webhook added later doesn't post everything from before it
        const [fresh] = await this.Db()`SELECT * FROM Tirian_Errors
            WHERE Status = 'open' AND Message_ID IS NULL AND Last_Seen > ${Now() - HOUR} AND EXISTS (
                SELECT 1 FROM Tirian_Error_Events WHERE Error_ID = Tirian_Errors.ID AND Is_Bot = 0 AND Seen > ${Now() - HOUR}
            ) ORDER BY Last_Seen LIMIT 1`;
        if (fresh !== undefined) {
            const event = await this.NewestEvent(fresh);
            const message = await this.#discord.Send(await this.Embed(fresh, event));
            if (message !== null) {
                await this.Notified(fresh, event, message);
            }
            return;
        }

        const [changed] = await this.Db()`SELECT * FROM Tirian_Errors
            WHERE Message_ID IS NOT NULL AND Message_ID != '' AND (
                Notified_Status != Status
                OR (Status = 'open' AND Notified_At < ${Now() - EDIT_EVERY} AND EXISTS (
                    SELECT 1 FROM Tirian_Error_Events WHERE Error_ID = Tirian_Errors.ID AND Is_Bot = 0 AND ID > Notified_Event
                ))
            ) ORDER BY Notified_At LIMIT 1`;
        if (changed !== undefined) {
            const event = await this.NewestEvent(changed);
            const message = await this.#discord.Edit(changed.Message_ID, await this.Embed(changed, event));
            if (message === "") {
                // someone deleted it, it gets a new one
                await this.Db()`UPDATE Tirian_Errors SET Message_ID = NULL WHERE ID = ${changed.ID}`;
            } else if (message !== null) {
                await this.Notified(changed, event, message);
            }
        }
    }

    // undefined when only bots had it
    async NewestEvent(error) {
        const [event] = await this.Db()`SELECT * FROM Tirian_Error_Events WHERE Error_ID = ${error.ID} AND Is_Bot = 0 ORDER BY ID DESC LIMIT 1`;
        return event;
    }

    // an empty message id means discord won't take it, so it isn't tried again
    async Notified(error, event, message) {
        await this.Db()`UPDATE Tirian_Errors SET Message_ID = ${message}, Notified_Event = ${event?.ID ?? error.Notified_Event},
            Notified_Status = ${error.Status}, Notified_At = ${Now()} WHERE ID = ${error.ID}`;
    }

    async Embed(error, event) {
        const [count] = await this.Db()`SELECT COUNT(*) AS Times FROM Tirian_Error_Events WHERE Error_ID = ${error.ID} AND Is_Bot = 0`;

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
        fields.push({ name: "Times", value: String(count.Times), inline: true });
        fields.push({ name: "First seen", value: "<t:" + error.First_Seen + ":R>", inline: true });
        fields.push({ name: "Last seen", value: "<t:" + (event?.Seen ?? error.Last_Seen) + ":R>", inline: true });

        const embed = {
            title: title.slice(0, 250),
            description: Discord.Code(error.Message, 1500),
            color: COLOURS[error.Status],
            fields: fields,
        };
        if (this.plugins.includes("admin") && this.config.URL !== "") {
            embed.url = this.SiteUrl() + "/tirian/admin/errors?id=" + error.ID;
        }
        return embed;
    }

    async Prune() {
        await this.Db()`DELETE FROM Tirian_Error_Events WHERE Seen < ${Now() - KEEP_EVENTS_DAYS * DAY}`;

        // finished with, or nothing left to show for it
        await this.Db()`DELETE Tirian_Error_Events FROM Tirian_Error_Events JOIN Tirian_Errors ON Tirian_Errors.ID = Error_ID
            WHERE Status = 'resolved' AND Last_Seen < ${Now() - 90 * DAY}`;
        await this.Db()`DELETE FROM Tirian_Errors
            WHERE NOT EXISTS (SELECT 1 FROM Tirian_Error_Events WHERE Error_ID = Tirian_Errors.ID)`;
        await this.Db()`DELETE FROM Tirian_Error_Traces
            WHERE NOT EXISTS (SELECT 1 FROM Tirian_Error_Events WHERE Trace_ID = Tirian_Error_Traces.ID)`;
        await this.#maps.Prune();
    }
}
