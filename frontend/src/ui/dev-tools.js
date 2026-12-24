import { D2 } from "../d2.js";
import { TirianIcons } from "../icons.js";
import { GetSetting, SetSetting } from "../utils/settings.js";
import { Timings } from "../utils/timings.js";
import { ServerTimings } from "./server-timings.js";
import { DrawServerTimings, DrawTimings } from "./timings-panel.js";
import { DrawWarnings } from "./warnings-panel.js";

// the open panel's key, so it's still open after a reload
const PANEL_SETTING = "tirian-dev-panel";

let tools = {};
let panel = null;

// link makes it a normal link. open can give back an element, that's shown as a panel until it's closed
// detail is text, or a function that's asked again every time the menu opens
function TirianTools(data) {
    return {
        "server": {
            "title": "Server timings",
            "icon": TirianIcons["server"],
            "detail": () => {
                const page = ServerTimings.page.data;
                return Math.round((page.finish - page.start) * 1000) + "ms";
            },
            "open": (close, title) => DrawServerTimings(title, close)
        },
        "client": {
            "title": "Client timings",
            "icon": TirianIcons["computer"],
            // they aren't done until everything has loaded
            "waitForLoad": true,
            "open": (close, title) => DrawTimings(title, Timings.BeStandardized(), close)
        },
        "warnings": {
            "title": "Warnings",
            "icon": TirianIcons["warning"],
            "detail": data.warnings.length,
            "hidden": data.warnings.length === 0,
            "open": (close, title) => DrawWarnings(title, data.warnings, close)
        },
        "admin": {
            "title": "Admin",
            "icon": TirianIcons["admin"],
            "hidden": data.admin === null,
            "link": data.admin
        }
    };
}

function ClosePanel() {
    if (panel !== null) {
        panel.dispatchEvent(new Event("close"));
        panel.remove();
        panel = null;
    }
    SetSetting(PANEL_SETTING, null);
}

function OpenTool(key) {
    ClosePanel();

    const el = tools[key].open(ClosePanel, tools[key].title);
    if (el instanceof Node) {
        panel = el;
        document.body.appendChild(panel);
        SetSetting(PANEL_SETTING, key);
    }
}

function RestorePanel() {
    const key = GetSetting(PANEL_SETTING, null);
    const tool = tools[key];
    if (tool === undefined || tool.hidden) {
        return;
    }

    if (tool.waitForLoad && document.readyState !== "complete") {
        window.addEventListener("load", () => OpenTool(key));
        return;
    }
    OpenTool(key);
}

function DetailText(tool) {
    if (typeof tool.detail === "function") {
        return tool.detail();
    }
    return tool.detail;
}

function DrawTool(key, menu) {
    const tool = tools[key];
    if (tool.hidden) {
        return;
    }

    let tag = "button";
    const attributes = { "dropdown-close": "" };
    if (tool.link !== undefined) {
        tag = "a";
        attributes["href"] = tool.link;
    }

    const item = D2.CustomPlus(tag, "dropdown-menu-item tirian-dev__item", attributes, () => {
        D2.BaseIcon(tool.icon ?? TirianIcons["dev"]);
        D2.Text("span", tool.title);
        if (tool.detail !== undefined) {
            const detail = D2.Text("span", DetailText(tool), "tirian-dev__detail");
            menu.addEventListener("open", () => {
                detail.textContent = DetailText(tool);
            });
        }
    });
    if (tool.open !== undefined) {
        item.addEventListener("click", () => OpenTool(key));
    }
}

// your own button in the dev menu, same objects as TirianTools. call it before tirian.Start()
export function AddDevTool(key, tool) {
    tools[key] = tool;
}

export function InitDevTools() {
    const data = ServerTimings.Read(document);
    if (data === null) {
        return;
    }
    ServerTimings.Start(data);

    // the site's own go last
    tools = { ...TirianTools(data), ...tools };

    const button = D2.CustomPlus("button", "tirian-dev__button", { "dropdown-button": "tirian-dev", "aria-label": "Dev tools" }, () => {
        D2.TirianIcon("dev");
    });
    if (data.warnings.length > 0) {
        button.classList.add("tirian-dev__button-warning");
    }

    const menu = D2.CustomPlus("div", "dropdown-content dropdown-menu tirian-dev__menu", { "dropdown": "tirian-dev", "dropdown-pos": "top-start" }, (el) => {
        for (const key in tools) {
            DrawTool(key, el);
        }
    });

    document.body.appendChild(button);
    document.body.appendChild(menu);

    RestorePanel();
}
