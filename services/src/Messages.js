import { chmod, unlink } from "node:fs/promises";

const CLOSE_MS = 5000;

// what php sends with Services::Send() and Services::Ask()
// a service is its own process, so this is always about the one that's running
class ServiceMessages {
    #handlers = new Map();
    #running = new Set();
    #server = null;
    #path = "";
    #service = null;

    // what the handler returns is the answer to an Ask()
    On(name, handler) {
        if (this.#handlers.has(name)) {
            throw new Error("There's already a handler for the message " + name);
        }
        this.#handlers.set(name, handler);
    }

    // the runner does this after Start(), so every handler is there before the first message
    async Listen(service, path) {
        this.#service = service;
        this.#path = path;
        // a crash leaves the old one behind
        await this.#Remove();
        this.#server = Bun.serve({
            unix: path,
            fetch: (request) => this.#Receive(request),
        });
        // php can run as another user
        await chmod(path, 0o666);
    }

    // stops listening, then waits for the messages that are still being handled
    async Close() {
        if (this.#server === null) {
            return;
        }
        const stopped = this.#server.stop();
        const done = Promise.allSettled([stopped, ...this.#running]);
        await Promise.race([done, Bun.sleep(CLOSE_MS)]);
        this.#server = null;
        await this.#Remove();
    }

    async #Remove() {
        try {
            await unlink(this.#path);
        } catch {
        }
    }

    // /send/<name> or /ask/<name>, see Services.php
    async #Receive(request) {
        const [, type, encoded] = new URL(request.url).pathname.split("/");
        const name = decodeURIComponent(encoded ?? "");
        if (!this.#handlers.has(name)) {
            const error = "Got the message " + name + ", but nothing handles it";
            this.#service.Error(error);
            return Response.json({ error: error }, { status: 404 });
        }

        const data = await request.json();
        const running = this.#Handle(name, data);
        this.#running.add(running);
        running.finally(() => this.#running.delete(running));

        if (type === "send") {
            return Response.json({ error: null });
        }
        const answer = await running;
        if (answer.error !== null) {
            return Response.json(answer, { status: 500 });
        }
        return Response.json(answer);
    }

    // never throws, one bad message shouldn't stop the service
    async #Handle(name, data) {
        try {
            const content = await this.#handlers.get(name)(data);
            return { error: null, content: content ?? null };
        } catch (e) {
            this.#service.Error("Message " + name + " failed: " + (e?.stack ?? e));
            return { error: String(e?.message ?? e), content: null };
        }
    }
}

export const Messages = new ServiceMessages();
