import { PageData } from "./page-data.js";

// what Intl should use: the site's language when the Translations plugin is on, undefined is the browser's own
export function SiteLocales() {
    const page = PageData("tirian-translations");
    if (page === undefined) {
        return undefined;
    }

    let locale = page.locale.replace("_", "-");
    if (page.debug) {
        locale = "en";
    }

    // en-GB and en-US write dates differently, the browser knows which one it is
    const start = locale.toLowerCase() + "-";
    const regional = navigator.languages.find((language) => language.toLowerCase().startsWith(start));
    if (regional !== undefined) {
        locale = regional;
    }
    return [locale, "en"];
}
