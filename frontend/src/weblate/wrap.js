// Translations::SetWrapper's js half, every t`` goes through wrap()
// translate mode (the site side of /tirian/translate) wraps every message in markers with its id
import { Requests } from "../requests.js";
import { PageData } from "../utils/page-data.js";

const translate = PageData("tirian-weblate", { translate: false }).translate;

// translate mode markers: \uE002id\uE003text\uE004, the overlay finds and strips them
// same as WeblateConnector::Mark in php
export function markMessage(id, text) {
    return "\uE002" + id + "\uE003" + text + "\uE004";
}

export function wrap(id, text) {
    if (!translate) {
        return text;
    }
    return markMessage(id, text);
}

if (translate) {
    // so php keeps translate mode on for requests from the /tirian/translate iframe
    Requests.Hook("request", (request) => {
        if (new URL(request.url, window.location.href).origin === window.location.origin) {
            request.headers.set("X-Translate-Mode", "1");
        }
    });
    // translate mode responses have markers in them, keep them apart
    Requests.Hook("cacheKey", (key) => "translate:" + key);

    // only downloaded in translate mode
    import("./overlay.js").then((overlay) => overlay.InitTranslateOverlay());
}
