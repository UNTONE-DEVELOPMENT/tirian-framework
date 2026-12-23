import { generateMessageId } from "@lingui/message-utils/generateMessageId";
import { i18n, page } from "./i18n.js";

export { i18n };

// for plain english strings that can't use the macros, marked with /*i18n*/ where they're written
export function translateMessage(message, values = {}) {
    return i18n._({ id: generateMessageId(message), message }, values);
}

// for messages from msg`` that pass extra values the english text doesn't use, so translators can select on them
export function translateWithValues(descriptor, values) {
    return i18n._({ ...descriptor, values: { ...descriptor.values, ...values } });
}

// rough last letter type of a name, for languages that inflect names differently (finnish -n / -in etc)
export function nameEnding(name) {
    const last = name.normalize("NFD").replace(/[\u0300-\u036f]/g, "").slice(-1).toLowerCase();

    if (/[aeiouy]/.test(last)) {
        return "vowel";
    }
    if (/[a-z]/.test(last)) {
        return "consonant";
    }
    return "other";
}

// every language of the site, for a picker
export function Languages() {
    return page.languages;
}

// the one the page is in, same as an item of Languages()
export function CurrentLanguage() {
    return page.languages.find((language) => language.Code === page.locale) ?? null;
}

// php reads the cookie, so the page has to load again
export function SetLanguage(code) {
    document.cookie = "lang=" + code + "; path=/; max-age=31536000; samesite=lax";
    location.reload();
}
