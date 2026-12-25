import { D2 } from "../d2.js";
import { Overlay } from "../ui/overlay.js";
import { PushToast } from "../ui/toasts.js";
import { AdminRequest, CronIsLate, Duration, Frequency, KeepFresh, Status, Time } from "./shared.js";

async function ShowRuns(task) {
    const response = await AdminRequest("task_runs", { task: task.name });
    const runs = response.content;

    const output = D2.Text("pre", "", "admin__output");

    async function ShowOutput(run, row) {
        for (const other of row.parentElement.children) {
            other.classList.remove("admin__run-active");
        }
        row.classList.add("admin__run-active");

        if (run.status === "running") {
            output.innerText = "Still running, the output is saved once it ends";
            return;
        }
        const response = await AdminRequest("task_output", { id: run.id });
        output.innerText = response.content.output;
        if (output.innerText === "") {
            output.innerText = "No output";
        }
    }

    const list = D2.Div("admin__runs", () => {
        for (const run of runs) {
            const row = D2.CustomPlus("button", "admin__run", { type: "button" }, () => {
                Status(run.status);
                Time(run.started);
                D2.Text("span", Duration(run.duration), "admin__dim");
            });
            row.addEventListener("click", () => ShowOutput(run, row));
        }
    });

    const panel = D2.Div("admin__panel admin__history", () => {
        D2.Text("h2", task.name);
        if (task.fast) {
            D2.Text("p", "It runs so often that only failed runs are saved", "admin__dim");
        } else if (runs.length === 0) {
            D2.Text("p", "No runs from the last 30 days", "admin__dim");
        }
    });
    if (runs.length > 0) {
        panel.append(D2.Div("admin__history-split", [list, output]));
        ShowOutput(runs[0], list.children[0]);
    }
    new Overlay(panel);
}

function When(task) {
    if (task.onDeploy === false) {
        return Frequency(task.frequency);
    }
    if (task.frequency === null) {
        return "On every deploy";
    }
    return Frequency(task.frequency) + ", and on every deploy";
}

export function ShowTasks(el) {
    async function RunTask(name, button) {
        button.disabled = true;
        const response = await AdminRequest("run_task", { task: name });
        if (response.success === true) {
            PushToast({ theme: "success", content: "Started " + name });
        }
        // it takes a moment to show up as running
        setTimeout(refresh, 700);
    }

    const refresh = KeepFresh("tasks", (data) => {
        const content = [];

        if (CronIsLate(data.cron)) {
            content.push(D2.Div("admin__panel admin__warning", () => {
                D2.Text("p", "Cron isn't running, so scheduled tasks won't start by themselves. harmony services:units prints what to set up.");
            }));
        }
        if (data.fastCron !== null && data.fastCron.late) {
            content.push(D2.Div("admin__panel admin__warning", () => {
                D2.Text("p", "Fast cron isn't running, so these won't start by themselves: " + data.fastCron.tasks.join(", ") + ". harmony services:units prints the service to set up.");
            }));
        }
        if (data.tasks.length === 0) {
            content.push(D2.Div("admin__panel", () => {
                D2.Text("p", "This site has no tasks yet, they go in site/Tasks.", "admin__dim");
            }));
        }

        content.push(D2.Div("admin__list", () => {
            for (const task of data.tasks) {
                D2.Div("admin__panel admin__row", () => {
                    D2.Div("admin__row-name", () => {
                        D2.Text("h2", task.name);
                        D2.Text("span", When(task), "admin__dim");
                    });
                    Status(task.status);
                    D2.Div("admin__row-time", () => {
                        if (task.lastRan !== null) {
                            Time(task.lastRan);
                        }
                        D2.Text("span", Duration(task.duration), "admin__dim");
                    });
                    D2.Div("admin__row-buttons", () => {
                        D2.Button("History", "", () => ShowRuns(task));
                        const run = D2.Button("Run now", "admin__primary", () => RunTask(task.name, run));
                        run.disabled = task.status === "running";
                    });
                });
            }
        }));
        el.replaceChildren(...content);
    });
}
