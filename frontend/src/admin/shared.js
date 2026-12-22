import { D2 } from "../d2.js";
import { DoRequest } from "../requests.js";

const REFRESH_MS = 5000;

const STATUSES = {
    success: ["Success", "good"],
    running: ["Running", "busy"],
    failed: ["Failed", "bad"],
    died: ["Stopped halfway", "bad"],
    never: ["Never ran", "idle"],
    up: ["Running", "good"],
    down: ["Not running", "bad"],
    problem: ["Has a problem", "bad"],
};

// other plugins give their whole path
export async function AdminRequest(path, data = {}) {
    if (path.startsWith("/")) {
        return await DoRequest("POST", path, data);
    }
    return await DoRequest("POST", "/api/tirian_admin/" + path, data);
}

// loads a page's data every few seconds, returns a function that does it right away
// getData is asked every time, for pages with filters
export function KeepFresh(path, show, getData = () => ({})) {
    let timer = null;

    async function Refresh() {
        clearTimeout(timer);
        if (document.hidden === false) {
            const response = await AdminRequest(path, getData());
            show(response.content);
        }
        // a failed request already showed why, so it stops there
        clearTimeout(timer);
        timer = setTimeout(Refresh, REFRESH_MS);
    }

    Refresh();
    return Refresh;
}

export function Status(name) {
    const status = STATUSES[name];
    return D2.Text("span", status[0], "admin__status admin__status-" + status[1]);
}

// times come from php in seconds
export function Time(seconds, className = "") {
    if (seconds === null) {
        return D2.Text("span", "Never", className);
    }
    return D2.TimeText("span", seconds * 1000, "relative", className);
}

export function Duration(seconds) {
    if (seconds === null) {
        return "";
    }
    if (seconds < 1) {
        return Math.round(seconds * 1000) + " ms";
    }
    if (seconds < 60) {
        return seconds.toFixed(1) + " s";
    }
    return Math.floor(seconds / 60) + " min " + Math.round(seconds % 60) + " s";
}

export function Frequency(seconds) {
    if (seconds === null) {
        return "Only by hand";
    }
    const units = [["day", 86400], ["hour", 3600], ["minute", 60]];
    for (const [unit, size] of units) {
        if (seconds % size === 0) {
            const amount = seconds / size;
            if (amount === 1) {
                return "Every " + unit;
            }
            return "Every " + amount + " " + unit + "s";
        }
    }
    return "Every " + seconds + " seconds";
}

// cron is meant to run every minute
export function CronIsLate(cron) {
    return cron === null || Date.now() / 1000 - cron > 180;
}
