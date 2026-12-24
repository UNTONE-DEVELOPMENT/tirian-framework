import { Marked } from "marked";
import { SanitizeHTML } from "../utils/sanitize.js";

// our own one, so a site changing marked's global options doesn't change this
const marked = new Marked();

// options: { breaks: false, tags: [], attributes: [], embeds: false }
export function Markdown(text, options = {}) {
    if (text === null || text === undefined) {
        return "";
    }
    const html = marked.parse(text, { breaks: options.breaks === true });
    return SanitizeHTML(html, options);
}
