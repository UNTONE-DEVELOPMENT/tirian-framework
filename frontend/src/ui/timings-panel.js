import { D2 } from "../d2.js";
import { GetSetting, SetSetting } from "../utils/settings.js";
import { DrawPanelTop } from "./dev-panel-top.js";
import { ServerTimings } from "./server-timings.js";

const MINUSCULE_SETTING = "tirian-dev-minuscule-timings";
// anything shorter is hidden until the checkbox is ticked
const MINUSCULE_MS = 0.1;

function FormatDuration(ms) {
    if (ms >= 1000) {
        return (ms / 1000).toFixed(2) + "s";
    }
    return ms.toFixed(2) + "ms";
}

function TotalTime(data) {
    return Math.max(data.finish - data.start, 0.000001);
}

// the panel without any rows, Show(data) fills it
// data is { start, finish, timings } from php or Timings.BeStandardized()
function CreatePanel(title, onClose) {
    const showMinuscule = GetSetting(MINUSCULE_SETTING, false);
    let info = null;
    let infoTitle = null;
    let infoDescription = null;
    let infoTrace = null;
    let list = null;

    function CloseInfo() {
        list.querySelectorAll(".active").forEach((el) => el.classList.remove("active"));
        info.classList.remove("active");
    }

    function ShowMinuscule(show) {
        SetSetting(MINUSCULE_SETTING, show);
        list.classList.toggle("show-minuscule", show);
        // the open one might have just been hidden
        if (list.querySelector(".minuscule.active") !== null) {
            CloseInfo();
        }
    }

    function DrawRow(timing, data) {
        const totalTime = TotalTime(data);
        const duration = (timing.finish - timing.start) * 1000;
        const row = D2.Div("tirian-timings__row", () => {
            D2.Text("span", timing.name, "tirian-timings__name");
            D2.Div("tirian-timings__track", () => {
                const bar = D2.Div("tirian-timings__bar");
                bar.style.left = ((timing.start - data.start) / totalTime) * 100 + "%";
                bar.style.width = ((timing.finish - timing.start) / totalTime) * 100 + "%";
                bar.style.setProperty("--tirian-timings-hue", timing.colour);
            });
            D2.Text("span", FormatDuration(duration), "tirian-timings__time");
        });
        if (duration < MINUSCULE_MS) {
            row.classList.add("minuscule");
        }

        row.addEventListener("click", () => {
            const isActive = row.classList.contains("active");

            CloseInfo();

            if (!isActive) {
                row.classList.add("active");
                info.classList.add("active");

                infoTitle.textContent = timing.name;
                // descriptions are html, queries come in a <pre>
                infoDescription.innerHTML = timing.description ?? "";
                infoTrace.innerText = timing.trace;
            }
        });
        return row;
    }

    function Show(data) {
        CloseInfo();
        // php lists them in the order they finished
        const timings = data.timings.toSorted((a, b) => a.start - b.start);
        list.replaceChildren(...timings.map((timing) => DrawRow(timing, data)));
        list.scrollTop = 0;
    }

    const el = D2.Div("tirian-timings", () => {
        info = D2.Div("tirian-timings__info", () => {
            infoTitle = D2.Text("h3");
            infoDescription = D2.Div("tirian-timings__description");
            infoTrace = D2.Text("pre");
        });
        D2.Div("tirian-timings__panel", () => {
            DrawPanelTop(title, onClose, () => {
                D2.Checkbox("Show minuscule timings", showMinuscule, "tirian-timings__minuscule", ShowMinuscule);
            });
            list = D2.Div("tirian-timings__list");
            list.classList.toggle("show-minuscule", showMinuscule);
        });
    });

    return { el, Show };
}

export function DrawTimings(title, data, onClose) {
    const panel = CreatePanel(title + ", " + FormatDuration(TotalTime(data) * 1000) + " total", onClose);
    panel.Show(data);
    return panel.el;
}

function EntryItem(name, entry) {
    return { "name": name + ", " + FormatDuration(TotalTime(entry.data) * 1000), "value": entry.id };
}

function ServerItems(title) {
    const items = [EntryItem(title, ServerTimings.page)];
    if (ServerTimings.requests.length > 0) {
        items.push({ "category": "Api requests" });
        for (const entry of ServerTimings.requests) {
            items.push(EntryItem(entry.name, entry));
        }
    }
    if (ServerTimings.earlierPages.length > 0) {
        items.push({ "category": "Earlier pages" });
        for (const entry of ServerTimings.earlierPages) {
            items.push(EntryItem(entry.name, entry));
        }
    }
    return items;
}

// the page's own, with a dropdown for the api requests and pages the page router left
export function DrawServerTimings(title, onClose) {
    let page = ServerTimings.page;
    let select = null;

    const panel = CreatePanel(() => {
        select = D2.Dropdown(ServerItems(title), page.id, true, (id) => {
            panel.Show(ServerTimings.Get(id).data);
        });
        select.dropdownContent.classList.add("tirian-timings__select");
    }, onClose);
    panel.Show(page.data);

    const stop = ServerTimings.OnChange(() => {
        const wasOnPage = select.value === page.id;
        const isNewPage = page !== ServerTimings.page;
        page = ServerTimings.page;
        select.setItems(ServerItems(title));

        // the page's own timings follow the page, anything else stays
        if (wasOnPage && isNewPage) {
            select.value = page.id;
            panel.Show(page.data);
        }
    });
    panel.el.addEventListener("close", stop);

    return panel.el;
}
