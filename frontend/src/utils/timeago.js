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
    // "around" is english only, timeAgo can be in another language
    if (formatter().resolvedOptions().locale.startsWith("en") === false) {
        return text;
    }
    // seconds stay exact, "in around 5 seconds" sounds silly
    if (LargestUnit(date).unit === "second" || /\d/.test(text) === false) {
        return text;
    }
    if (text.startsWith("in ")) {
        return text.replace("in ", "in around ");
    }
    return "around " + text;
}

function Plural(amount, unit) {
    if (amount === 1) {
        return amount + " " + unit;
    }
    return amount + " " + unit + "s";
}

// "4 years 2 months ago"
export function timeAgoLarge(date) {
    if (translated !== null) {
        return translated.large(date);
    }
    const now = new Date();
    const future = date.getTime() > now.getTime();
    let start = date;
    let end = now;
    if (future) {
        start = now;
        end = date;
    }

    // calendar-accurate diff by walking year/month/day components
    let years = end.getFullYear() - start.getFullYear();
    let months = end.getMonth() - start.getMonth();
    let days = end.getDate() - start.getDate();

    if (days < 0) {
        months -= 1;
        // days in the month before `end`'s month
        const prevMonth = new Date(end.getFullYear(), end.getMonth(), 0);
        // jan 31 to mar 1 would still be below 0
        days = Math.max(0, days + prevMonth.getDate());
    }

    if (months < 0) {
        years -= 1;
        months += 12;
    }

    const parts = [];
    if (years > 0) {
        parts.push(Plural(years, "year"));
    }
    if (months > 0) {
        parts.push(Plural(months, "month"));
    }
    // only show days if under a year, otherwise it gets noisy
    if (years === 0 && days > 0) {
        parts.push(Plural(days, "day"));
    }

    // under a day the normal one says it better
    if (parts.length === 0) {
        return timeAgo(date);
    }
    if (future) {
        return "in " + parts.join(" ");
    }
    return parts.join(" ") + " ago";
}
