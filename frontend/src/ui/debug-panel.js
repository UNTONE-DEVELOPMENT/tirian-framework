import { D2 } from "../d2.js";

// reads the timings json php puts in <script type="application/json" id="tirian-timings">
export function InitDebugPanel() {
    const source = document.getElementById("tirian-timings");
    if (source === null) {
        return null;
    }

    let timings = [];
    try {
        timings = JSON.parse(source.textContent);
    } catch (e) {
        console.error("tirian timings are not valid json", e);
        return null;
    }
    if (Array.isArray(timings) === false || timings.length === 0) {
        return null;
    }

    let first = Infinity;
    let last = 0;
    for (const timing of timings) {
        if (timing.start < first) {
            first = timing.start;
        }
        if (timing.finish !== null && timing.finish > last) {
            last = timing.finish;
        }
    }
    const total = Math.max(last - first, 0.000001);

    const panel = D2.Div("tirian-debug");
    panel.hidden = true;

    const toggle = D2.Button("timings " + Math.round(total * 1000) + "ms", "tirian-debug__toggle");
    toggle.addEventListener("click", () => {
        panel.hidden = !panel.hidden;
    });

    D2._appendChildren(panel, () => {
        D2.Text("h3", "Server timings, " + (total * 1000).toFixed(1) + "ms total");
        D2.Div("tirian-debug__list", () => {
            for (const timing of timings) {
                let finish = timing.finish;
                if (finish === null) {
                    finish = last;
                }
                const left = ((timing.start - first) / total) * 100;
                const width = Math.max(((finish - timing.start) / total) * 100, 0.3);
                const ms = ((finish - timing.start) * 1000).toFixed(2);

                const row = D2.Div("tirian-debug__row", () => {
                    D2.Text("span", timing.name, "tirian-debug__name");
                    D2.Div("tirian-debug__track", () => {
                        const bar = D2.Div("tirian-debug__bar");
                        bar.style.left = left + "%";
                        bar.style.width = width + "%";
                        bar.style.background = "hsl(" + timing.colour + ", 55%, 55%)";
                    });
                    D2.Text("span", ms + "ms", "tirian-debug__ms");
                });

                let tooltip = timing.name;
                if (timing.description) {
                    tooltip += "\n" + timing.description;
                }
                if (timing.trace) {
                    tooltip += "\n\n" + timing.trace;
                }
                row.title = tooltip;
            }
        });
    });

    document.body.appendChild(toggle);
    document.body.appendChild(panel);

    return { toggle, panel };
}
