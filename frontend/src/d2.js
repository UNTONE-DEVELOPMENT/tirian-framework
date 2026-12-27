import { Icons, TirianIcons } from "./icons.js";
import { SiteLocales } from "./utils/locale.js";
import { timeAgo, timeAgoApprox, timeAgoLarge } from "./utils/timeago.js";

export class D2 {
    static _currentParent = null;

    // what D2.Icon uses, one of Icons or a site's own like "anthera-{name}"
    static IconDefault = Icons.Lucide_Regular;

    static _appendChildren(parent, children) {
        if (typeof children === "function") {
            const prevParent = D2._currentParent;
            D2._currentParent = parent;
            const ret = children(parent);
            if (ret instanceof Node) {
                parent.appendChild(ret);
            } else if (Array.isArray(ret)) {
                for (const child of ret) {
                    if (child instanceof Node) parent.appendChild(child);
                }
            }
            D2._currentParent = prevParent;
        } else if (Array.isArray(children)) {
            for (const child of children) {
                D2._appendChildren(parent, child);
            }
        } else if (children instanceof Node) {
            parent.appendChild(children);
        } else if (typeof children === "string" || typeof children === "number") {
            parent.appendChild(document.createTextNode(children));
        }
    }

    static _createElement(tag, className = "", children, attr = null) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        // attrs before insertion - browser reads kind/src on <track>, etc. at insert time
        if (attr) {
            for (let key in attr) el.setAttribute(key, attr[key]);
        }
        D2._appendChildren(el, children);
        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    static Div(className, children) {
        return D2._createElement("div", className, children);
    }

    static DivLink(link, className, children) {
        var el = D2._createElement("a", className, children);
        el.href = link;
        return el;
    }

    static Image(className, src, children, alt = "", lazyload = false) {
        const img = D2._createElement("img", className, children);
        // an unset src would request "undefined" relative to the current page
        if (src) {
            if (lazyload) {
                img.setAttribute("data-src", src);
                img.classList.add("lazy");
            } else {
                img.src = src;
            }
        }
        img.alt = alt;
        return img;
    }

    static LazyImage(className, src, baseSrc, children) {
        const img = D2._createElement("img", className, children);
        img.setAttribute("data-src", src);
        img.src = baseSrc;
        img.classList.add("lazy");
        return img;
    }

    static Icon(name, children) {
        return D2.IconExt(name, D2.IconDefault, children);
    }

    // an icon from one type only, D2.IconExt("heart", Icons.Phosphor_Fill)
    static IconExt(name, type, children) {
        return D2._createElement("i", type.replaceAll("{name}", name), children);
    }

    static Custom(tag, className, children) {
        return D2._createElement(tag, className, children);
    }

    static CustomPlus(tag, className, attr, children) {
        return D2._createElement(tag, className, children, attr);
    }

    // the js side of View::Island, props go straight onto the element so they don't need to be json
    // type: react or svelte, name: the path under components/islands without the extension.
    // tirian/react or tirian/svelte has to be mounted for it to render
    static Island(type, name, props = {}, className = "") {
        const island = document.createElement(type + "-island");
        island.setAttribute("island", name);
        if (className) island.className = className;
        // before it's inserted, connectedCallback reads these
        island.islandProps = props;
        if (D2._currentParent) D2._currentParent.appendChild(island);
        return island;
    }

    static ReactIsland(name, props = {}, className = "") {
        return D2.Island("react", name, props, className);
    }

    static SvelteIsland(name, props = {}, className = "") {
        return D2.Island("svelte", name, props, className);
    }

    static Text(tag, text = "", className = "") {
        const el = document.createElement(tag);
        el.innerText = text;
        if (className) el.className = className;
        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    static StyledText(tag, text, className = "") {
        const el = document.createElement(tag);
        el.innerHTML = text;
        if (className) el.className = className;
        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    // text with <0>text</0> and <0/> tags
    // each tag is either an element to put there or a tag name to wrap the text in
    static TaggedText(tag, message, tags = [], className = "") {
        const el = document.createElement(tag);
        D2.FillTagged(el, message, tags);
        if (className) el.className = className;
        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    // same as TaggedText, but fills an element that's already on the page
    static FillTagged(el, message, tags = []) {
        el.replaceChildren();
        let last = 0;
        for (const match of message.matchAll(/<(\d+)>(.*?)<\/\1>|<(\d+)\/>/gs)) {
            el.append(message.slice(last, match.index));
            last = match.index + match[0].length;

            let index = match[3];
            if (match[1] !== undefined) {
                index = match[1];
            }
            let child = tags[parseInt(index)];
            if (child === undefined) continue;
            if (typeof child === "string") {
                child = document.createElement(child);
            }

            // <0>text</0> puts the text inside, <0/> drops the element in as is
            if (match[1] !== undefined) {
                child.replaceChildren(match[2]);
            }
            el.append(child);
        }
        el.append(message.slice(last));
    }

    static OTabButton(text, page) {
        const button = D2.Custom("button", "tab");
        button.innerText = text;
        button.setAttribute("otab-button", page);
        return button;
    }

    static OTabPage(className, page, children) {
        const pageEl = D2.Div(className);
        pageEl.setAttribute("otab-name", page);
        if (children) D2._appendChildren(pageEl, children);
        return pageEl;
    }

    static OTabArea(className, name, defaultPage, options = [], children) {
        const area = D2.Div(className);
        area.setAttribute("otab-default", defaultPage);
        area.setAttribute("otab-container", name);
        for (var option of options) {
            area.setAttribute(option, "");
        }
        if (children) D2._appendChildren(area, children);
        return area;
    }

    static BrandIcon(icon) {
        const i = document.createElement("i");
        i.setAttribute("brand", icon);
        if (D2._currentParent) D2._currentParent.appendChild(i);
        return i;
    }

    static SimpleIcon(icon) {
        return D2.BrandIcon(icon);
    }

    static BaseIcon(icon) {
        const i = document.createElement("i");
        i.className = icon;
        if (D2._currentParent) D2._currentParent.appendChild(i);
        return i;
    }

    // for tirian's own widgets, sites can swap these with TirianIcons
    static TirianIcon(icon) {
        return D2.BaseIcon(TirianIcons[icon]);
    }

    // always lucide, whatever the default is
    static LucideIcon(icon) {
        const i = document.createElement("i");
        i.setAttribute("data-lucide", icon);
        if (D2._currentParent) D2._currentParent.appendChild(i);
        return i;
    }

    static Button(text, type = "", cb) {
        let button = D2._interactableBase(text, type, "button");
        if (cb) button.addEventListener("click", cb);
        return button;
    }

    static IconButton(icon, text, type = "", buttonType = "button icon-button") {
        const button = D2._interactableBase("", type, buttonType);
        const iconEl = D2.Icon(icon);
        button.appendChild(iconEl);
        if (text !== "") {
            const textEl = D2.Text("p", text);
            button.appendChild(textEl);
        }
        return button;
    }

    static IconOnlyButton(icon, type = "", buttonType = "button icon-button only-icon-button") {
        return D2.IconButton(icon, "", type, buttonType);
    }

    static BaseButton(text, className, children = null) {
        const button = document.createElement("button");
        button.className = className;
        button.innerText = text;
        if (D2._currentParent) D2._currentParent.appendChild(button);
        if (children) D2._appendChildren(button, children);
        return button;
    }

    static Input(placeholder = "", type = "text", value = "") {
        const input = document.createElement("input");
        input.className = "input " + type;
        input.placeholder = placeholder;
        input.value = value;
        input.type = type;
        if (D2._currentParent) D2._currentParent.appendChild(input);
        return input;
    }

    static TextArea(placeholder, rows = 2, value = "") {
        const textarea = document.createElement("textarea");
        textarea.className = "input";
        textarea.placeholder = placeholder;
        textarea.value = value;
        textarea.rows = rows;
        if (D2._currentParent) D2._currentParent.appendChild(textarea);
        return textarea;
    }

    // a searchable-dropdown, .value works like a select's. options are [{ name, value }]
    // the element isn't imported here since it uses D2 itself, start-base.js does that
    static Dropdown(options, value, searchable = false, onChange = null) {
        const dropdown = D2.Custom("searchable-dropdown");
        dropdown.searchable = searchable;

        const items = options.filter((option) => option.category === undefined || option.category === null);
        let index = items.findIndex((item) => item.value == value);
        if (index === -1) {
            index = 0;
        }

        dropdown.create(options, "name", index);
        // set after create(), that runs it for the default too
        dropdown.callback = (item, previous) => {
            if (onChange === null) return;
            if (previous !== null && item.value === previous.value) return;
            onChange(item.value);
        };
        return dropdown;
    }

    static LimitedInput(label, type, limit) {
        var outer = D2.Div("input-limited");
        var input = D2.Input(label, type);
        input.classList.add("slideinput");
        var limitCounter = D2.Text("p", "/" + limit);
        var limitCounterBig = D2.Text("span", "");
        limitCounter.prepend(limitCounterBig);

        outer.appendChild(input);
        outer.appendChild(limitCounter);

        input.addEventListener("input", () => {
            const length = input.value.length;
            limitCounterBig.textContent = length;

            if (length > limit) {
                input.classList.add("invalid");
                input.setCustomValidity(`Input cannot exceed ${limit} characters`);
            } else {
                input.classList.remove("invalid");
                input.setCustomValidity("");
            }
        });

        limitCounterBig.textContent = input.value.length;

        return {
            el: outer, input
        };
    }

    static Checkbox(label = "", checked = false, className = "", cb = null) {
        return D2._checkable("cb", "checkbox", label, checked, className, cb);
    }

    static Toggle(label = "", checked = false, className = "", cb = null) {
        return D2._checkable("tg", "toggle", label, checked, className, cb);
    }

    static _checkable(prefix, inputClass, label, checked, className, cb) {
        const id = `${prefix}-${Math.random().toString(36).slice(2, 8)}`;
        const wrapper = document.createElement("div");
        wrapper.className = `toggle-text ${className}`.trim();

        const input = document.createElement("input");
        input.type = "checkbox";
        input.className = inputClass;
        input.id = id;
        input.checked = checked;

        const lbl = document.createElement("label");
        lbl.htmlFor = id;
        lbl.textContent = label;

        wrapper.appendChild(input);
        wrapper.appendChild(lbl);

        if (D2._currentParent) D2._currentParent.appendChild(wrapper);

        if (cb) {
            input.addEventListener("change", () => {
                cb(input.checked);
            });
        }

        return { el: wrapper, input };
    }

    static Fieldset(className = "", children) {
        const el = document.createElement("fieldset");
        if (className) el.className = className;
        D2._appendChildren(el, children);
        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    static Label(forId = "", children) {
        const el = document.createElement("label");
        if (forId) el.htmlFor = forId;
        D2._appendChildren(el, children);
        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    static Link(text, className = "", link = "") {
        const el = document.createElement("a");
        el.innerText = text;
        if (className) el.className = className;
        if (D2._currentParent) D2._currentParent.appendChild(el);
        el.href = link;
        return el;
    }

    // plain text with any urls in it turned into links, no html allowed through
    static LinkedText(tag, text = "", className = "") {
        const el = document.createElement(tag);
        if (className) el.className = className;
        let last = 0;
        for (const match of text.matchAll(/https?:\/\/[^\s<>"]+/g)) {
            let url = match[0];
            // trailing punctuation is almost always the sentence, not the link
            while (/[.,;:!?)\]]$/.test(url)) {
                if (url.endsWith(")") && url.split("(").length > url.split(")").length - 1) break;
                url = url.slice(0, -1);
            }
            el.append(text.slice(last, match.index));
            const link = document.createElement("a");
            link.href = url;
            link.target = "_blank";
            link.rel = "noopener";
            link.innerText = url;
            el.append(link);
            last = match.index + url.length;
        }
        el.append(text.slice(last));
        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    static _interactableBase(text, type = "", baseType, tag = "button") {
        const el = document.createElement(tag);
        el.className = `${baseType} ${type}`.trim();

        if (typeof text === "string") {
            el.innerText = text;
        } else {
            el.innerText = "";
            el.appendChild(text);
        }

        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    static Wrap(el) {
        return el;
    }

    // the class on the div Loader wraps the spinner in
    static LoaderClass = "loader";

    // a site's own spinner goes in <template id="spinner"> in its layout, otherwise it's tirian's
    static Spinner(small = true) {
        let spinner;
        const template = document.querySelector("template#spinner");
        if (template !== null) {
            spinner = template.content.firstElementChild.cloneNode(true);
            if (small === true) {
                spinner.classList.add("spinner-small");
            }
        } else {
            spinner = document.createElement("div");
            spinner.className = "t-spinner";
            if (small === true) {
                spinner.classList.add("t-spinner-small");
            }
        }
        if (D2._currentParent) D2._currentParent.appendChild(spinner);
        return spinner;
    }

    static Loader(small = true) {
        const el = document.createElement("div");
        el.className = D2.LoaderClass;
        el.appendChild(D2.Spinner(small));
        if (D2._currentParent) D2._currentParent.appendChild(el);
        return el;
    }

    static LoaderArea(text = "Loading...") {
        return D2.Div("loader-container", () => {
            D2.Loader(true);
            D2.Text("p", text);
        });
    }

    // pass the click event so the popup shows next to the cursor
    static Copied(event = null, text = "copied!") {
        let x = window.innerWidth / 2;
        let y = window.innerHeight / 2;

        if (event === null) {
            event = window.event;
        }
        if (event && typeof event.clientX === "number") {
            x = event.clientX;
            y = event.clientY;
        }

        const el = D2.Div("copied-popup", () => {
            D2.Text("p", text);
        });

        el.style.position = "fixed";
        el.style.left = `${x}px`;
        el.style.top = `${y}px`;

        setTimeout(() => {
            el.remove();
        }, 2000);

        return el;
    }

    static _toDate(time) {
        if (time instanceof Date) {
            return time;
        }
        return new Date(time);
    }

    // mode: "default", "approx" ("in around 2 hours") or "large" ("4 years 2 months ago")
    static TimeRelative(time, settings = {}) {
        const date = D2._toDate(time);

        if (settings.mode === "approx") {
            return timeAgoApprox(date);
        }
        if (settings.mode === "large") {
            return timeAgoLarge(date);
        }
        return timeAgo(date);
    }

    // uses the visitor's regional format, or the site's language with the Translations plugin
    // time: "none", "minutes" or "seconds" - style: "numeric" (22/08/2012) or "short" (22 Aug 2012)
    static TimeFull(time, settings = {}) {
        const date = D2._toDate(time);
        const options = {};

        if (settings.style === "short") {
            options.day = "numeric";
            options.month = "short";
            options.year = "numeric";
        } else {
            options.day = "2-digit";
            options.month = "2-digit";
            options.year = "numeric";
        }

        if (settings.time === "minutes" || settings.time === "seconds") {
            options.hour = "2-digit";
            options.minute = "2-digit";
        }
        if (settings.time === "seconds") {
            options.second = "2-digit";
        }

        return date.toLocaleString(SiteLocales(), options);
    }

    // relative: "3 hours ago" with the full date as tooltip
    // absolute: "22 Aug 2012" with the relative time as tooltip
    static TimeTexts(time, mode = "relative") {
        if (time == null) {
            return { text: "", tooltip: "" };
        }
        const date = D2._toDate(time);

        if (mode === "absolute") {
            return {
                text: D2.TimeFull(date, { style: "short" }),
                tooltip: D2.TimeRelative(date)
            };
        }
        return {
            text: D2.TimeRelative(date),
            tooltip: D2.TimeFull(date, { time: "minutes" })
        };
    }

    static TimeText(tag, time, mode = "relative", className = "") {
        const texts = D2.TimeTexts(time, mode);
        const el = D2.Text(tag, texts.text, className);
        if (texts.tooltip !== "") {
            el.setAttribute("tooltip", texts.tooltip);
        }
        return el;
    }
}
