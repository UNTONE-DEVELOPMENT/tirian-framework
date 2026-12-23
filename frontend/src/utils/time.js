// "2026-12-23 10:00:00" from the database is utc, new Date() alone would read it as local time. null without a date
export function UTCify(date) {
    if (!date) {
        return null;
    }
    if (date.includes("T") || date.endsWith("Z")) {
        return new Date(date);
    }
    return new Date(date.replace(" ", "T") + "Z");
}

// seconds to "3:07"
export function MinutesSeconds(time) {
    const minutes = Math.floor(time / 60);
    const seconds = String(time % 60).padStart(2, "0");
    return minutes + ":" + seconds;
}
