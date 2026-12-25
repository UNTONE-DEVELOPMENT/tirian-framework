// ported from anthera (frontend/src/js/elements/advanced-text-field-v2.js)
// the editor is loaded on demand so it doesn't weigh down every page

import "../css/advanced-text-field-v2.css";
import { D2 } from "../d2.js";
import { RenderUserText } from "../user-text/index.js";
import { debounce } from "../utils/debounce.js";
import { GetSetting, SetSetting } from "../utils/settings.js";

const DEFAULT_HEIGHT = "500px";
const MIN_HEIGHT = 200;
const KEY_STEP = 20;
const PREVIEW_DELAY = 700;

let urlTabHack = false;

export default class AdvancedTextFieldV2 extends HTMLElement {
    // default texts, change them with SetStrings
    static strings = {
        loading: "Loading editor...",
        resize: "Resize editor",
    };

    static SetStrings(strings) {
        Object.assign(AdvancedTextFieldV2.strings, strings);
    }

    constructor() {
        super();
        this.loaded = false;
        this.finishEvent = new Event("finishevent");
        this.editor = null;
        this.pendingContent = null;
        this.heightSetting = null;
    }

    async init() {
        // before the imports, the page can change while they load
        this.heightSetting = "editor-height:" + window.location.pathname;
        if (this.id) {
            this.heightSetting += "#" + this.id;
        }

        const [{Editor}] = await Promise.all([
            import("@toast-ui/editor"),
            import("@toast-ui/editor/dist/toastui-editor.css"),
            import("@toast-ui/editor/dist/theme/toastui-editor-dark.css")
        ]);

        // images and links only take urls, no file upload tab
        if (!urlTabHack) {
            urlTabHack = true;
            window.addEventListener("click", () => {
                let element = document.querySelector('.toastui-editor-tabs .tab-item[aria-label="URL"]');
                if (element) {
                    element.click();
                }
                let file = document.querySelector('[aria-label="File"]');
                if (file) {
                    file.style.display = "none";
                }
            });
        }

        this.innerHTML = "<div id='editor'></div>";

        this.editor = new Editor({
            el: this.querySelector("#editor"),
            previewStyle: this.getAttribute("preview-style") || "vertical",
            height: GetSetting(this.heightSetting, null) ?? this.getDefaultHeight(),
            minHeight: "80px",
            initialValue: this.pendingContent ?? "",
            usageStatistics: false,
            autofocus: !this.hasAttribute("no-autofocus"),
            theme: "dark"
        });

        if (this.hasAttribute("user-text")) {
            this.useServerPreview();
        }

        this.appendChild(this.createResizeHandle());
    }

    // the editor's own preview doesn't know about mentions or which html is allowed
    useServerPreview() {
        const preview = this.querySelector(".toastui-editor-md-preview");
        const own = preview.querySelector(".toastui-editor-contents");
        const content = D2.Div("user-text-preview " + this.getAttribute("user-text"));
        preview.appendChild(content);
        let latest = "";

        const update = async () => {
            const text = this.getContent();
            latest = text;
            const html = await RenderUserText(text);
            if (latest !== text) {
                return;
            }
            // better than nothing when the server can't
            own.hidden = html !== null;
            content.hidden = html === null;
            if (html !== null) {
                content.innerHTML = html;
            }
        };
        this.editor.on("change", debounce(update, PREVIEW_DELAY));
        update();

        // theirs goes by the elements in their own preview
        this.editor.removeToolbarItem("scrollSync");
        this.editor.exec("toggleScrollSync", { active: false });
        const writing = this.querySelector(".toastui-editor-md-container .ProseMirror");
        writing.addEventListener("scroll", () => {
            const position = writing.scrollTop / (writing.scrollHeight - writing.clientHeight);
            preview.scrollTop = position * (preview.scrollHeight - preview.clientHeight);
        });
    }

    getDefaultHeight() {
        return this.getAttribute("height") || DEFAULT_HEIGHT;
    }

    getCurrentHeight() {
        return this.querySelector("#editor").offsetHeight;
    }

    resizeTo(height) {
        this.editor.setHeight(Math.max(MIN_HEIGHT, Math.round(height)) + "px");
    }

    saveHeight() {
        SetSetting(this.heightSetting, this.editor.getHeight());
    }

    createResizeHandle() {
        const handle = D2.CustomPlus("div", "advanced-text-field-resize", {
            "role": "separator",
            "aria-orientation": "horizontal",
            "aria-label": AdvancedTextFieldV2.strings.resize,
            "tabindex": "0"
        });

        let startY = 0;
        let startHeight = 0;
        let moved = false;

        const move = (event) => {
            moved = true;
            this.resizeTo(startHeight + event.clientY - startY);
        };
        const stop = () => {
            handle.classList.remove("dragging");
            handle.removeEventListener("pointermove", move);
            if (moved) {
                this.saveHeight();
            }
        };

        handle.addEventListener("pointerdown", (event) => {
            if (event.button !== 0) {
                return;
            }
            startY = event.clientY;
            startHeight = this.getCurrentHeight();
            moved = false;
            handle.setPointerCapture(event.pointerId);
            handle.classList.add("dragging");
            handle.addEventListener("pointermove", move);
            handle.addEventListener("lostpointercapture", stop, { once: true });
        });

        handle.addEventListener("keydown", (event) => {
            let step = 0;
            if (event.key === "ArrowDown") {
                step = KEY_STEP;
            }
            if (event.key === "ArrowUp") {
                step = -KEY_STEP;
            }
            if (step === 0) {
                return;
            }
            event.preventDefault();
            this.resizeTo(this.getCurrentHeight() + step);
            this.saveHeight();
        });

        // back to how it started
        handle.addEventListener("dblclick", () => {
            this.editor.setHeight(this.getDefaultHeight());
            SetSetting(this.heightSetting, null);
        });

        return handle;
    }

    connectedCallback() {
        this.innerText = AdvancedTextFieldV2.strings.loading;
        this.init().then(() => {
            this.dispatchEvent(this.finishEvent);
            this.loaded = true;
        });
    }

    getContent() {
        return this.editor ? this.editor.getMarkdown() : "";
    }

    setContent(content) {
        if (content == null) return;
        if (this.editor) {
            this.editor.setMarkdown(content, !this.hasAttribute("no-autofocus"));
        } else {
            // not loaded yet, init picks it up
            this.pendingContent = content;
        }
    }
}

try {
    customElements.define("advanced-text-field-v2", AdvancedTextFieldV2);
} catch (e) {
    // already defined
}
