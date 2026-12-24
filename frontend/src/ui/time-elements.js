import { D2 } from "../d2.js";
import { UTCify } from "../utils/time.js";
import { OnPageChange } from "./observer.js";

// server rendered <time data-time="..." data-time-mode="relative|absolute">
function HydrateTime(element) {
    const date = UTCify(element.getAttribute("data-time"));
    element.removeAttribute("data-time");
    if (date === null || isNaN(date.getTime())) {
        return;
    }

    const texts = D2.TimeTexts(date, element.getAttribute("data-time-mode") || "relative");
    element.innerText = texts.text;
    element.setAttribute("tooltip", texts.tooltip);
    element.setAttribute("datetime", date.toISOString());
}

function Apply() {
    for (const element of document.querySelectorAll("time[data-time]")) {
        HydrateTime(element);
    }
}

export function InitTimeElements() {
    OnPageChange(Apply);
}
