import { D2 } from "../d2.js";
import { AdminRequest, CronIsLate, KeepFresh, Time } from "./shared.js";

function Card(title, value, note, bad, link = null) {
    let className = "admin__card";
    if (bad) {
        className += " admin__card-bad";
    }

    const fill = () => {
        D2.Text("span", title, "admin__dim");
        D2.Text("strong", value);
        if (typeof note === "function") {
            note();
        } else {
            D2.Text("span", note, "admin__dim");
        }
    };

    if (link !== null) {
        return D2.DivLink(link, className, fill);
    }
    return D2.Div(className, fill);
}

function CronCard(title, cron, late) {
    let value = "Running";
    if (cron === null) {
        value = "Never ran";
    } else if (late) {
        value = "Stopped";
    }
    Card(title, value, () => {
        if (cron !== null) {
            Time(cron, "admin__dim");
        } else {
            D2.Text("span", "Set it up with harmony services:units", "admin__dim");
        }
    }, late, "/tirian/admin/tasks");
}

function TasksCard(tasks) {
    const broken = tasks.filter((task) => task.status === "failed" || task.status === "died");
    let note = "None failing";
    if (broken.length > 0) {
        note = "Failing: " + broken.map((task) => task.name).join(", ");
    }
    Card("Tasks", tasks.length, note, broken.length > 0, "/tirian/admin/tasks");
}

function ServicesCard(services) {
    const down = services.filter((service) => service.alive === false || service.problem !== null);
    let note = "All running";
    if (services.length === 0) {
        note = "This site has none";
    } else if (down.length > 0) {
        note = "Look at: " + down.map((service) => service.name).join(", ");
    }
    Card("Services", services.length, note, down.length > 0, "/tirian/admin/services");
}

function DiskCard(free, total) {
    const gigabyte = 1024 * 1024 * 1024;
    Card("Disk space", Math.round(free / gigabyte) + " GB free", "of " + Math.round(total / gigabyte) + " GB", free / total < 0.1);
}

export function ShowOverview(el) {
    const refresh = KeepFresh("overview", (data) => {
        el.replaceChildren(
            D2.Div("admin__cards", () => {
                CronCard("Cron", data.cron, CronIsLate(data.cron));
                if (data.fastCron !== null) {
                    CronCard("Fast cron", data.fastCron.seen, data.fastCron.late);
                }
                TasksCard(data.tasks);
                ServicesCard(data.services);
                DiskCard(data.diskFree, data.diskTotal);

                let mode = "Production";
                if (data.dev) {
                    mode = "Dev mode";
                }
                Card("PHP", data.php, mode, false);
            }),
            D2.Div("admin__panel admin__maintenance", () => {
                D2.Div("", () => {
                    D2.Text("h2", "Maintenance mode");
                    D2.Text("p", "Visitors get the maintenance page while this is on. The admin keeps working.", "admin__dim");
                });
                const toggle = D2.Toggle("", data.maintenance, "", async (on) => {
                    await AdminRequest("maintenance", { on: on });
                    refresh();
                });
                toggle.input.setAttribute("aria-label", "Maintenance mode");
            })
        );
    });
}
