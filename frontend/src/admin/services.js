import { D2 } from "../d2.js";
import { PushToast } from "../ui/toasts.js";
import { AdminRequest, KeepFresh, Status, Time } from "./shared.js";

export function ShowServices(el) {
    async function Restart(name, button) {
        button.disabled = true;
        const response = await AdminRequest("restart_service", { service: name });
        if (response.success === true) {
            PushToast({ theme: "success", content: name + " will restart in a few seconds" });
        }
    }

    KeepFresh("services", (services) => {
        if (services.length === 0) {
            el.replaceChildren(D2.Div("admin__panel", () => {
                D2.Text("p", "This site has no services yet, they go in site/Services.", "admin__dim");
            }));
            return;
        }

        el.replaceChildren(D2.Div("admin__list", () => {
            for (const service of services) {
                D2.Div("admin__panel admin__row", () => {
                    D2.Div("admin__row-name", () => {
                        D2.Text("h2", service.name);
                        if (service.alive && service.problem !== null) {
                            D2.Text("span", service.problem, "admin__dim");
                        }
                    });

                    if (service.alive && service.problem !== null) {
                        Status("problem");
                    } else if (service.alive) {
                        Status("up");
                    } else {
                        Status("down");
                    }

                    D2.Div("admin__row-time", () => {
                        if (service.alive) {
                            D2.Text("span", "Started", "admin__dim");
                            Time(service.started);
                        } else if (service.seen !== null) {
                            D2.Text("span", "Last seen", "admin__dim");
                            Time(service.seen);
                        }
                    });

                    D2.Div("admin__row-buttons", () => {
                        const restart = D2.Button("Restart", "", () => Restart(service.name, restart));
                        restart.disabled = service.alive === false;
                    });
                });
            }
        }));
    });
}
