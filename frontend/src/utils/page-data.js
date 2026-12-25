import { ReadObjects } from "../objects/index.js";

// data php printed with View::PageData, parsed once so changes made to it stick around for the page
const cache = new WeakMap();

export function PageData(key, fallback) {
    const element = document.querySelector(`script[page-data="${CSS.escape(key)}"]`);
    if (element === null) {
        return fallback;
    }
    if (!cache.has(element)) {
        cache.set(element, ReadObjects(JSON.parse(element.textContent)));
    }
    return cache.get(element);
}
