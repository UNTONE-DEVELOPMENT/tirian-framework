// one webhook, slow enough that discord never has to refuse anything
const GAP_MS = 2100;
const RETRY_MS = 30000;

export class Discord {
    #url;
    #nextAt = 0;

    constructor(webhook) {
        this.#url = new URL(webhook);
    }

    // text in a code block, so visitors can't put formatting or links in it
    static Code(text, limit) {
        let short = String(text).replaceAll("```", "'''");
        if (short.length > limit) {
            short = short.slice(0, limit) + "...";
        }
        return "```\n" + short + "\n```";
    }

    Ready() {
        return Date.now() >= this.#nextAt;
    }

    async Wait() {
        const left = this.#nextAt - Date.now();
        if (left > 0) {
            await Bun.sleep(Math.min(left, RETRY_MS));
        }
    }

    // the message's id, null to try again later, empty when discord won't ever take it
    async Send(embed) {
        const url = new URL(this.#url);
        url.searchParams.set("wait", "true");
        const response = await this.#Request("POST", url, embed);
        if (response === null || response === "") {
            return response;
        }
        return response.id;
    }

    // same as Send, webhooks can edit their own messages
    async Edit(id, embed) {
        const url = new URL(this.#url);
        url.pathname = url.pathname.replace(/\/+$/, "") + "/messages/" + id;
        const response = await this.#Request("PATCH", url, embed);
        if (response === null || response === "") {
            return response;
        }
        return id;
    }

    async #Request(method, url, embed) {
        // the webhook is gone, see below
        if (this.#nextAt === Infinity) {
            return null;
        }
        this.#nextAt = Date.now() + GAP_MS;

        let response = null;
        let body = {};
        try {
            response = await fetch(url, {
                method: method,
                headers: { "Content-Type": "application/json" },
                // error messages can have @everyone in them
                body: JSON.stringify({ embeds: [embed], allowed_mentions: { parse: [] } }),
                signal: AbortSignal.timeout(10000),
            });
            body = await response.json();
        } catch (e) {
            console.error("Discord didn't answer: " + e.message);
            this.#nextAt = Date.now() + RETRY_MS;
            return null;
        }

        if (response.ok) {
            if (response.headers.get("X-RateLimit-Remaining") === "0") {
                const wait = Number(response.headers.get("X-RateLimit-Reset-After") ?? 0) * 1000;
                this.#nextAt = Math.max(this.#nextAt, Date.now() + wait);
            }
            return body;
        }

        if (response.status === 429) {
            this.#nextAt = Date.now() + Number(body.retry_after ?? 5) * 1000;
            return null;
        }

        console.error("Discord answered " + response.status + ": " + JSON.stringify(body));
        // the webhook itself is gone, discord blocks people who keep trying those
        if (response.status === 401 || body.code === 10015) {
            this.#nextAt = Infinity;
            return null;
        }
        if (response.status >= 500) {
            this.#nextAt = Date.now() + RETRY_MS;
            return null;
        }
        return "";
    }
}
