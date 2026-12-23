import { i18n } from "@lingui/core";
import { compileMessage } from "@lingui/message-utils/compileMessage";
import { wrap } from "virtual:tirian/translations-wrapper";
import { PageData } from "../utils/page-data.js";
import { Scramble } from "./scramble.js";

// every t`...` imports i18n from here, so the catalog is always active before any of them run
// nothing in here can use the macros itself
export const page = PageData("tirian-translations", { locale: "en", messages: {}, languages: [], debug: false });

// catalogs are raw icu strings straight from the po files
i18n.setMessagesCompiler(compileMessage);

if (page.debug) {
    i18n.loadAndActivate({ locale: "en", messages: {} });
} else {
    i18n.loadAndActivate({ locale: page.locale.replace("_", "-"), messages: page.messages });
}

// the macros call _, useLingui calls t
function ReplaceTranslate(translate) {
    i18n._ = translate;
    i18n.t = translate;
}

// every message becomes "id scrambled english"
if (page.debug) {
    const translate = i18n._.bind(i18n);
    ReplaceTranslate((id, values, options) => {
        let descriptor = id;
        if (typeof id !== "object") {
            descriptor = { id, message: options?.message };
        }

        const message = Scramble(descriptor.message ?? descriptor.id);
        const text = translate({ id: descriptor.id, message }, values ?? descriptor.values, { formats: options?.formats });
        return descriptor.id + " " + text;
    });
}

// from Translations::SetWrapper, null without one
if (wrap !== null) {
    const translate = i18n._.bind(i18n);
    ReplaceTranslate((id, values, options) => {
        let messageId = id;
        if (typeof id === "object") {
            messageId = id.id;
        }
        return wrap(messageId, translate(id, values, options));
    });
}

export { i18n };
