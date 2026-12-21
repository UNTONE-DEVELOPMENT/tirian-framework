// any element with tooltip="..." gets a tippy tooltip, including ones added later
// tippy is only downloaded once a page actually has one
let tippy = null;
let loading = null;

async function Load() {
    if (loading === null) {
        loading = Promise.all([
            import("tippy.js"),
            import("tippy.js/dist/tippy.css"),
        ]).then((modules) => {
            tippy = modules[0].default;
        });
    }
    await loading;
}

async function Apply() {
    const elements = document.querySelectorAll("[tooltip]");
    if (elements.length === 0) {
        return;
    }
    await Load();

    for (const element of elements) {
        // a later Apply may have got here first
        if (!element.hasAttribute("tooltip")) {
            continue;
        }
        tippy(element, { content: element.getAttribute("tooltip") });
        element.removeAttribute("tooltip");
    }
}

export function InitTooltips() {
    Apply();
    new MutationObserver(Apply).observe(document.body, { childList: true, subtree: true });
}
