import { D2 } from "../d2.js";
import { Overlay } from "../ui/overlay.js";
import { AdminRequest, KeepFresh, Time } from "./shared.js";

const KINDS = { php: "PHP", js: "JavaScript", task: "Task", service: "Service" };
const STATUSES = { open: "Open", resolved: "Resolved", ignored: "Ignored" };
const ACTIONS = { open: "Reopen", resolved: "Resolve", ignored: "Ignore" };

function Place(error) {
    if (error.file === "") {
        return "";
    }
    return error.file + ":" + error.line;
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
        lines.push(event.userAgent);
    }
    lines.push("", event.trace);
    return lines.join("\n").trim();
}

export function ShowErrors(el) {
    let status = "open";

    async function SetStatus(error, next, overlay) {
        await AdminRequest("/api/tirian_admin_errors/set_status", { id: error.id, status: next });
        overlay.remove();
        refresh();
    }

    async function ShowError(id) {
        const response = await AdminRequest("/api/tirian_admin_errors/get", { id: id });
        if (response.success !== true) {
            return;
        }
        const error = response.content;
        const output = D2.Text("pre", "", "admin__output");

        const list = D2.Div("admin__runs", () => {
            for (const event of error.events) {
                const row = D2.CustomPlus("button", "admin__run", { type: "button" }, () => {
                    Time(event.seen);
                });
                row.addEventListener("click", () => {
                    for (const other of list.children) {
                        other.classList.remove("admin__run-active");
                    }
                    row.classList.add("admin__run-active");
                    output.innerText = EventDetails(event);
                });
            }
        });

        let overlay = null;
        const panel = D2.Div("admin__panel admin__history", () => {
            D2.Div("admin__error-top", () => {
                D2.Div("admin__row-name", () => {
                    D2.Text("h2", error.type);
                    D2.Text("p", error.message);
                    D2.Text("span", Place(error), "admin__dim");
                });
                D2.Div("admin__row-buttons", () => {
                    for (const next in ACTIONS) {
                        if (next !== error.status) {
                            D2.Button(ACTIONS[next], "", () => SetStatus(error, next, overlay));
                        }
                    }
                });
            });
        });
        if (error.events.length > 0) {
            panel.append(D2.Div("admin__history-split", [list, output]));
            list.children[0].click();
        } else {
            panel.append(D2.Text("p", "The details are only kept for 30 days", "admin__dim"));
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
            const row = D2.CustomPlus("button", "admin__panel admin__error", { type: "button" }, () => {
                D2.Div("admin__row-name", () => {
                    D2.Text("span", KINDS[error.kind] + ", " + error.type, "admin__dim");
                    D2.Text("strong", error.message, "admin__error-message");
                    D2.Text("span", Place(error), "admin__dim");
                });
                D2.Div("admin__row-time", () => {
                    Time(error.lastSeen);
                    let times = "Once";
                    if (error.times > 1) {
                        times = error.times + " times";
                    }
                    D2.Text("span", times, "admin__dim");
                });
            });
            row.addEventListener("click", () => ShowError(error.id));
            rows.push(row);
        }
        content.replaceChildren(...rows);
    }, () => ({ status: status }));

    // discord links straight to one
    const id = new URLSearchParams(location.search).get("id");
    if (id !== null) {
        ShowError(id);
    }
}
