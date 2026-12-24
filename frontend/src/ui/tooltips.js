import { OnPageChange } from "./observer.js";

// any element with tooltip="..." gets a tippy tooltip, including ones added later
// tippy is only downloaded once a page actually has one
let tippy = null;
let loading = null;
// only the ones made here, sites attach their own tippys and those are left alone
const instances = new WeakMap();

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

function SetTooltip(element) {
    const content = element.getAttribute("tooltip");
    const props = {};
    if (element.hasAttribute("tooltip-placement")) {
        props.placement = element.getAttribute("tooltip-placement");
    }

    let instance = instances.get(element);
    if (instance === undefined) {
        instance = tippy(element, props);
        instances.set(element, instance);
    } else {
        instance.setProps(props);
    }
    instance.setContent(content);

    // no empty boxes
    if (content === "") {
        instance.disable();
    } else {
        instance.enable();
    }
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
        SetTooltip(element);
        element.removeAttribute("tooltip");
    }
}

export function InitTooltips() {
    OnPageChange(Apply);

    // the shared observer only sees new elements, this is for tooltip="..." set on existing ones
    // removing the attribute in Apply fires this once more, which then finds nothing to do
    const observer = new MutationObserver(Apply);
    observer.observe(document.body, { subtree: true, attributes: true, attributeFilter: ["tooltip"] });
}
