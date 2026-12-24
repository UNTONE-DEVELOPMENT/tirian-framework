import { msg, t } from "@lingui/core/macro";
import { SiteLocales } from "../utils/locale.js";
import { LargestUnit, SetTranslatedTimes, timeAgo } from "../utils/timeago.js";
import { translateWithValues } from "./index.js";

// the english in timeago.js, in every language. only in the build when the Translations plugin is on

// intl builds the sentence, then the number is swapped for "around <number>"
// so translators only have one string, and plurals and word order are already right
function Approx(date) {
    const { unit, value } = LargestUnit(date);
    // "in around 5 seconds" sounds silly
    if (unit === "second") {
        return timeAgo(date);
    }

    let before = "";
    let number = "";
    let after = "";
    for (const part of new Intl.RelativeTimeFormat(SiteLocales(), { numeric: "always" }).formatToParts(value, unit)) {
        if (part.type !== "literal") {
            number += part.value;
        } else if (number === "") {
            before += part.value;
        } else {
            after += part.value;
        }
    }

    const around = t({
        message: `around ${number}`,
        comment: "Goes in front of the number in relative times, so \"in 2 hours\" becomes \"in around 2 hours\" and \"3 days ago\" becomes \"around 3 days ago\". Only translate the word for around/about.",
    });
    return before + around + after;
}

function Large(date) {
    const now = new Date();
    const future = date > now;
    let start = date;
    let end = now;
    if (future) {
        start = now;
        end = date;
    }

    let years = end.getFullYear() - start.getFullYear();
    let months = end.getMonth() - start.getMonth();
    let days = end.getDate() - start.getDate();
    if (days < 0) {
        months--;
        // the length of the month before the end's. jan 31 to mar 1 would still be below 0
        days = Math.max(0, days + new Date(end.getFullYear(), end.getMonth(), 0).getDate());
    }
    if (months < 0) {
        years--;
        months += 12;
    }

    // under a day the normal one says it better. older browsers don't have DurationFormat
    const simple = timeAgo(date);
    if ((years === 0 && months === 0 && days === 0) || Intl.DurationFormat === undefined) {
        return simple;
    }

    const parts = { years, months };
    if (years === 0) {
        parts.days = days;
    }
    const duration = new Intl.DurationFormat(SiteLocales(), { style: "long" }).format(parts);

    if (future) {
        return translateWithValues(msg({
            message: `in ${duration}`,
            comment: "{duration} is already translated, like \"4 years, 2 months\". This is for a time in the future. If your language can't make this grammatical, translate it as just {simple}, which is already translated like \"in 4 years\".",
        }), { simple });
    }
    return translateWithValues(msg({
        message: `${duration} ago`,
        comment: "{duration} is already translated, like \"4 years, 2 months\". This is for a time in the past. If your language can't make this grammatical, translate it as just {simple}, which is already translated like \"4 years ago\".",
    }), { simple });
}

SetTranslatedTimes({ approx: Approx, large: Large });
