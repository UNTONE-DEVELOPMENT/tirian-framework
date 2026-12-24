import { OnPageChange } from "./observer.js";

// every textarea grows with what's in it, including ones added later
// no-autosize on it or anything around it opts out, and code editors are left alone
// autosize is only downloaded once a page actually has one
const skip = "[no-autosize], [class*='toastui-editor'], .monaco-editor, .cm-editor";
const applied = new WeakSet();
let autosize = null;
let loading = null;

async function Load() {
    if (loading === null) {
        loading = import("autosize").then((module) => {
            autosize = module.default;
        });
    }
    await loading;
}

async function Apply() {
    const textareas = [];
    for (const textarea of document.querySelectorAll("textarea")) {
        if (!applied.has(textarea) && textarea.closest(skip) === null) {
            textareas.push(textarea);
        }
    }
    if (textareas.length === 0) {
        return;
    }
    await Load();

    for (const textarea of textareas) {
        // a later Apply may have got here first
        if (applied.has(textarea)) {
            continue;
        }
        applied.add(textarea);
        autosize(textarea);
        // hidden ones can't be measured, by now it can be
        textarea.addEventListener("focus", () => {
            UpdateAutosize(textarea);
        });
    }
}

// for after setting .value from js, does nothing if it isn't applied
export function UpdateAutosize(textarea) {
    textarea.dispatchEvent(new Event("autosize:update"));
}

export function InitAutosize() {
    OnPageChange(Apply);
}
