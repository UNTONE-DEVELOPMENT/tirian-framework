import DOMPurify from "dompurify";

const TAGS = [
    "font", "b", "i", "em", "strong", "u", "span", "div", "p", "code", "pre",
    "h1", "h2", "h3", "h4", "h5", "h6", "br", "hr", "del", "ul", "li", "ol", "blockquote",
    "table", "thead", "tbody", "tr", "th", "td", "a", "img", "sup", "sub", "dl", "dt", "dd", "kbd",
];

const ATTRIBUTES = [
    "color", "href", "target", "title", "src", "alt", "width", "height",
    "border", "colspan", "rowspan", "class", "style",
];

// what style="" can have. nothing that moves things, a link with position: fixed could cover the whole page
const STYLES = [
    "color", "background", "background-color", "opacity",
    "font-family", "font-size", "font-style", "font-weight", "letter-spacing", "line-height", "word-spacing",
    "text-align", "text-decoration", "vertical-align",
    "width", "min-width", "max-width", "height", "min-height", "max-height", "overflow",
    "padding", "padding-top", "padding-right", "padding-bottom", "padding-left",
    "border", "border-top", "border-right", "border-bottom", "border-left",
    "border-color", "border-style", "border-width", "border-radius",
];

// iframes only get through with embeds on, and only from these
const EMBED_HOSTS = ["www.youtube-nocookie.com", "www.youtube.com", "youtube.com", "player.vimeo.com"];
const EMBED_ATTRIBUTES = ["allow", "allowfullscreen", "frameborder", "referrerpolicy"];

let hooked = false;

// the browser reads it, so there's no odd way of writing something that gets past the list
function CleanStyle(text) {
    const style = document.createElement("span").style;
    style.cssText = text;

    const clean = document.createElement("span").style;
    for (const name of STYLES) {
        const value = style.getPropertyValue(name);
        if (value !== "") {
            clean.setProperty(name, value);
        }
    }
    return clean.cssText;
}

// added once, adding them per call stacks them up
function Hook() {
    if (hooked) {
        return;
    }
    hooked = true;

    DOMPurify.addHook("uponSanitizeElement", (node, data) => {
        if (data.tagName !== "iframe") {
            return;
        }
        let allowed = false;
        try {
            allowed = EMBED_HOSTS.includes(new URL(node.getAttribute("src")).hostname);
        } catch (e) {
        }
        if (!allowed) {
            node.parentNode.removeChild(node);
        }
    });

    DOMPurify.addHook("uponSanitizeAttribute", (node, data) => {
        if (data.attrName !== "style") {
            return;
        }
        data.attrValue = CleanStyle(data.attrValue);
        if (data.attrValue === "") {
            data.keepAttr = false;
        }
    });

    // comments-section puts these straight into api urls, so no dots, slashes or query strings
    DOMPurify.addHook("uponSanitizeAttribute", (node, data) => {
        if (node.nodeName.toLowerCase() !== "comments-section") {
            return;
        }
        if (data.attrName !== "section" && data.attrName !== "ref") {
            return;
        }
        if (!/^[\w-]+$/.test(data.attrValue)) {
            data.keepAttr = false;
        }
    });
}

// extra: { tags: [], attributes: [], embeds: false }, tags and attributes on top of the defaults (custom elements etc)
export function SanitizeHTML(html, extra = null) {
    Hook();

    let tags = TAGS;
    let attributes = ATTRIBUTES;
    if (extra !== null) {
        tags = tags.concat(extra.tags ?? []);
        attributes = attributes.concat(extra.attributes ?? []);
        if (extra.embeds === true) {
            tags = tags.concat(["iframe"]);
            attributes = attributes.concat(EMBED_ATTRIBUTES);
        }
    }

    // dompurify checks every attribute it doesn't know against the uri regex, which drops things like width="250"
    // only href and src are actually urls
    const notUrls = [];
    for (const attribute of attributes) {
        if (attribute !== "href" && attribute !== "src") {
            notUrls.push(attribute);
        }
    }

    return DOMPurify.sanitize(html, {
        ALLOWED_TAGS: tags,
        ALLOWED_ATTR: attributes,
        ADD_URI_SAFE_ATTR: notUrls,
        ALLOWED_URI_REGEXP: /^https?:/,
        // a <style> at the very start would otherwise get hoisted into <head> and dropped
        FORCE_BODY: true,
    });
}
