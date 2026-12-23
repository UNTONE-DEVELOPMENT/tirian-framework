import { Requests } from "../requests.js";

// they come with their sql and traces, a page that polls would keep collecting them
const MAX_KEPT = 50;

// php's timings for the page and for every api request since, for the dev menu
// an entry is { id, name, data }, data is { start, finish, timings }
export class ServerTimings {
    static page = null;
    // newest first
    static earlierPages = [];
    static requests = [];

    static counterId = 1;
    static callbacks = new Set();

    // the json php puts in <script type="application/json" id="tirian-timings">, null outside dev
    static Read(root) {
        const source = root.querySelector("#tirian-timings");
        if (source === null) {
            return null;
        }
        try {
            return JSON.parse(source.textContent);
        } catch (e) {
            console.error("tirian timings are not valid json", e);
            return null;
        }
    }

    static Start(data) {
        ServerTimings.page = ServerTimings.CreateEntry(window.location.pathname, data);

        Requests.Hook("received", (resp) => ServerTimings.AddRequest(resp));
        // the page router's pages bring their own
        window.addEventListener("tirian:page-change", (e) => ServerTimings.AddPage(e.detail.page));
    }

    static CreateEntry(name, data) {
        const entry = { id: ServerTimings.counterId, name, data };
        ServerTimings.counterId++;
        return entry;
    }

    static AddRequest(resp) {
        const data = resp.data?.timings;
        if (!Array.isArray(data?.timings)) {
            return;
        }
        // descriptions are drawn as html, only trust our own
        const url = new URL(resp.req.url, window.location.href);
        if (url.origin !== window.location.origin) {
            return;
        }

        let name = resp.req.method + " " + url.pathname + url.search;
        if (resp.status >= 400) {
            name += " (" + resp.status + ")";
        }
        ServerTimings.requests.unshift(ServerTimings.CreateEntry(name, data));
        ServerTimings.requests.splice(MAX_KEPT);
        ServerTimings.RunCallbacks();
    }

    static AddPage(page) {
        const data = ServerTimings.Read(page);
        if (data === null) {
            return;
        }

        ServerTimings.earlierPages.unshift(ServerTimings.page);
        ServerTimings.earlierPages.splice(MAX_KEPT);
        ServerTimings.page = ServerTimings.CreateEntry(window.location.pathname, data);
        ServerTimings.RunCallbacks();
    }

    static Get(id) {
        const entries = [ServerTimings.page, ...ServerTimings.requests, ...ServerTimings.earlierPages];
        return entries.find((entry) => entry.id === id);
    }

    static RunCallbacks() {
        for (const callback of ServerTimings.callbacks) {
            callback();
        }
    }

    // runs when there's a new page or request, returns a function that removes it
    static OnChange(callback) {
        ServerTimings.callbacks.add(callback);
        return () => ServerTimings.callbacks.delete(callback);
    }
}
