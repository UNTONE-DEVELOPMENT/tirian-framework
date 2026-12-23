import { SiteLocales } from "./locale.js";

const UNITS = [
    ["year", 365 * 24 * 60 * 60],
    ["month", 30 * 24 * 60 * 60],
    ["day", 24 * 60 * 60],
    ["hour", 60 * 60],
    ["minute", 60],
    ["second", 1]
];

// approx and large in the site's language, only set when the Translations plugin is on
let translated = null;

export function SetTranslatedTimes(times) {
    translated = times;
}

function formatter() {
    return new Intl.RelativeTimeFormat(SiteLocales(), { numeric: "auto" });
}

export function LargestUnit(date) {
    const seconds = Math.round((date.getTime() - Date.now()) / 1000);
    const abs = Math.abs(seconds);

    for (const [unit, size] of UNITS) {
        if (abs >= size || unit === "second") {
            return { unit, value: Math.round(seconds / size) };
        }
    }
}

export function timeAgo(date) {
    const { unit, value } = LargestUnit(date);
    return formatter().format(value, unit);
}

export function timeAgoApprox(date) {
    if (translated !== null) {
        return translated.approx(date);
    }
    const text = timeAgo(date);
    if (/\d/.test(text) === false) {
        return text;
    }
    return "around " + text;
}

// "4 years 2 months ago"
export function timeAgoLarge(date) {
    if (translated !== null) {
        return translated.large(date);
    }
    let seconds = Math.round((date.getTime() - Date.now()) / 1000);
    const future = seconds > 0;
    seconds = Math.abs(seconds);

    const parts = [];
    for (const [unit, size] of UNITS) {
        if (parts.length >= 2) {
            break;
        }
        const amount = Math.floor(seconds / size);
        if (amount > 0) {
            seconds -= amount * size;
            let label = unit;
            if (amount !== 1) {
                label += "s";
            }
            parts.push(amount + " " + label);
        }
    }

    if (parts.length === 0) {
        return "just now";
    }
    if (future) {
        return "in " + parts.join(" ");
    }
    return parts.join(" ") + " ago";
}
