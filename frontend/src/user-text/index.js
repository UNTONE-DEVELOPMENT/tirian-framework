import { DoRequest } from "../requests.js";

const MAX_KNOWN = 100;

// text => html, so the same text isn't asked for twice
const known = new Map();

// the html UserText::Render gives in php, null when the server didn't want to
export async function RenderUserText(text) {
    if (text.trim() === "") {
        return "";
    }
    if (known.has(text)) {
        return known.get(text);
    }

    let resp;
    try {
        resp = await DoRequest("POST", "/api/tirian/user-text", { text }, { toast: false });
    } catch {
        return null;
    }
    if (resp.success !== true) {
        return null;
    }

    if (known.size >= MAX_KNOWN) {
        known.clear();
    }
    known.set(text, resp.content.Html);
    return resp.content.Html;
}
