const UNITS = [
    ["year", 365 * 24 * 60 * 60],
    ["month", 30 * 24 * 60 * 60],
    ["day", 24 * 60 * 60],
    ["hour", 60 * 60],
    ["minute", 60],
    ["second", 1]
];

function formatter() {
    return new Intl.RelativeTimeFormat(undefined, { numeric: "auto" });
}

export function timeAgo(date) {
    const seconds = Math.round((date.getTime() - Date.now()) / 1000);
    const abs = Math.abs(seconds);

    for (const [unit, size] of UNITS) {
        if (abs >= size || unit === "second") {
            return formatter().format(Math.round(seconds / size), unit);
        }
    }
    return "";
}

export function timeAgoApprox(date) {
    const text = timeAgo(date);
    if (/\d/.test(text) === false) {
        return text;
    }
    return "around " + text;
}

// "4 years 2 months ago"
export function timeAgoLarge(date) {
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
