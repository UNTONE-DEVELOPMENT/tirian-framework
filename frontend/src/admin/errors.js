import { D2 } from "../d2.js";
import { Overlay } from "../ui/overlay.js";
import { PushToast } from "../ui/toasts.js";
import { AdminRequest, KeepFresh, Time } from "./shared.js";

const KINDS = { php: "PHP", js: "JavaScript", task: "Task", service: "Service" };
const STATUSES = { open: "Open", resolved: "Resolved", ignored: "Ignored" };
// same as TirianAdminErrors.php
const EVENTS_PER_PAGE = 50;
const ACTIONS = { open: "Reopen", resolved: "Resolve", ignored: "Ignore" };

function Place(error) {
    if (error.file === "") {
        return "";
    }
    return error.file + ":" + error.line;
}

// "Firefox 140, Windows", empty when the user agent says neither
function Platform(event) {
    const browser = (event.browser + " " + event.version).trim();
    return [browser, event.os].filter((part) => part !== "").join(", ");
}

function Counts(list) {
    return list.map((entry) => entry.name + " (" + entry.times + ")").join(", ");
}

function EventDetails(event) {
    const lines = [];
    if (event.url !== "") {
        lines.push((event.method + " " + event.url).trim());
    }
    if (event.user !== null) {
        lines.push("User " + event.user);
    }
    if (event.userAgent !== "") {
        if (Platform(event) !== "") {
            lines.push(Platform(event));
        }
        lines.push(event.userAgent);
    }
    lines.push("", event.trace);
    return lines.join("\n").trim();
}

function HowOften(error) {
    let times = "Once";
    if (error.times > 1) {
        times = error.times + " times";
    }
    if (error.botTimes === error.times) {
        return times + ", only bots";
    }
    if (error.botTimes > 0) {
        return times + ", " + error.botTimes + " by bots";
    }
    return times;
}

// the newest time it happened, and every browser it happened in
function ErrorText(error) {
    const lines = [KINDS[error.kind] + ", " + error.type, error.message];
    if (Place(error) !== "") {
        lines.push(Place(error));
    }
    if (error.events.length === 0) {
        return lines.join("\n");
    }

    const newest = error.events[0];
    lines.push("", "Last seen " + D2.TimeFull(newest.seen * 1000, { time: "seconds" }));
    lines.push(EventDetails(newest));

    if (error.userAgents.length > 0) {
        lines.push("", "User agents", ...error.userAgents);
    }
    return lines.join("\n");
}

async function CopyError(error) {
    try {
        await navigator.clipboard.writeText(ErrorText(error));
    } catch (e) {
        PushToast({ theme: "error", content: "Couldn't copy that, your browser didn't allow it" });
        return;
    }
    PushToast({ theme: "success", content: "Copied the error", time: 3 });
}

export function ShowErrors(el) {
    let status = "open";
    let hideBots = true;

    // numbers, a sent false can come out as text
    function BotOption() {
        return { hideBots: Number(hideBots) };
    }

    async function GetError(id) {
        return await AdminRequest("/api/tirian_admin_errors/get", { id: id, ...BotOption() });
    }

    async function SetStatus(error, next, overlay) {
        await AdminRequest("/api/tirian_admin_errors/set_status", { id: error.id, status: next });
        overlay.remove();
        refresh();
    }

    // the list doesn't have the traces in it
    async function CopyFromList(id) {
        const response = await GetError(id);
        if (response.success !== true) {
            return;
        }
        CopyError(response.content);
    }

    async function ShowError(id) {
        const response = await GetError(id);
        if (response.success !== true) {
            return;
        }
        const error = response.content;
        const output = D2.Text("pre", "", "admin__output");
        // the checkbox can change while this is open
        const option = BotOption();

        const list = D2.Div("admin__runs");
        function AddEvents(events) {
            for (const event of events) {
                const row = D2.CustomPlus("button", "admin__run", { type: "button" }, () => {
                    Time(event.seen);
                    let bot = "";
                    if (event.bot) {
                        bot = "Bot";
                    }
                    // there even when empty, so the browser goes on the line below
                    D2.Text("span", bot, "admin__dim");
                    D2.Text("span", Platform(event), "admin__dim");
                });
                row.addEventListener("click", () => {
                    for (const other of list.children) {
                        other.classList.remove("admin__run-active");
                    }
                    row.classList.add("admin__run-active");
                    output.innerText = EventDetails(event);
                });
                list.append(row);
            }
            if (events.length < EVENTS_PER_PAGE) {
                return;
            }

            const more = D2.Button("Show older", "", async () => {
                more.disabled = true;
                try {
                    const before = events.at(-1).id;
                    const response = await AdminRequest("/api/tirian_admin_errors/events", { id: id, before: before, ...option });
                    more.remove();
                    AddEvents(response.content);
                } finally {
                    more.disabled = false;
                }
            });
            list.append(more);
        }
        AddEvents(error.events);

        let overlay = null;
        const panel = D2.Div("admin__panel admin__history", () => {
            D2.Div("admin__error-top", () => {
                D2.Div("admin__row-name", () => {
                    D2.Text("h2", error.type);
                    D2.Text("p", error.message);
                    D2.Text("span", Place(error), "admin__dim");
                });
                D2.Div("admin__row-buttons", () => {
                    D2.Button("Copy", "", () => CopyError(error));
                    for (const next in ACTIONS) {
                        if (next !== error.status) {
                            D2.Button(ACTIONS[next], "", () => SetStatus(error, next, overlay));
                        }
                    }
                });
            });
        });
        if (error.browsers.length > 0) {
            panel.append(D2.Div("admin__dim", () => {
                D2.Text("div", "Browsers: " + Counts(error.browsers));
                D2.Text("div", "Systems: " + Counts(error.systems));
            }));
        }
        if (error.events.length > 0) {
            panel.append(D2.Div("admin__history-split", [list, output]));
            list.children[0].click();
        } else {
            panel.append(D2.Text("p", "Only bots have had this one, turn off Hide bots to see it", "admin__dim"));
        }
        overlay = new Overlay(panel);
    }

    const tabs = D2.Div("admin__tabs", () => {
        for (const name in STATUSES) {
            const tab = D2.Button(STATUSES[name], "", () => {
                status = name;
                MarkTab();
                refresh();
            });
            tab.setAttribute("error-status", name);
        }
        D2.Checkbox("Hide bots", hideBots, "admin__hide-bots", (checked) => {
            hideBots = checked;
            refresh();
        });
    });
    const content = D2.Div("admin__list");
    el.replaceChildren(tabs, content);

    function MarkTab() {
        for (const tab of tabs.children) {
            tab.classList.toggle("admin__primary", tab.getAttribute("error-status") === status);
        }
    }
    MarkTab();

    const refresh = KeepFresh("/api/tirian_admin_errors/list", (errors) => {
        if (errors.length === 0) {
            content.replaceChildren(D2.Div("admin__panel", () => {
                D2.Text("p", "Nothing here", "admin__dim");
            }));
            return;
        }

        const rows = [];
        for (const error of errors) {
            rows.push(D2.Div("admin__panel admin__error", () => {
                const open = D2.CustomPlus("button", "admin__error-open", { type: "button" }, () => {
                    D2.Div("admin__row-name", () => {
                        D2.Text("span", KINDS[error.kind] + ", " + error.type, "admin__dim");
                        D2.Text("strong", error.message, "admin__error-message");
                        D2.Text("span", Place(error), "admin__dim");
                    });
                    D2.Div("admin__row-time", () => {
                        Time(error.lastSeen);
                        D2.Text("span", HowOften(error), "admin__dim");
                    });
                });
                open.addEventListener("click", () => ShowError(error.id));
                D2.Button("Copy", "", () => CopyFromList(error.id));
            }));
        }
        content.replaceChildren(...rows);
    }, () => ({ status: status, ...BotOption() }));

    // discord links straight to one
    const id = new URLSearchParams(location.search).get("id");
    if (id !== null) {
        ShowError(id);
    }
}
