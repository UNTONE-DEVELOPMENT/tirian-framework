// what a script in JS/Views exports when the page has to be able to start and stop
// init runs once the page is there, destroy when the page router leaves it
export class View {
    // aborted when the page goes away, pass it to listeners on window and document
    signal = null;
    controller = null;

    constructor() {
        this.controller = new AbortController();
        this.signal = this.controller.signal;
    }

    async init() {
    }

    // anything the signal can't clean up goes in an override, call super.destroy() too
    destroy() {
        this.controller.abort();
    }
}

let first = null;

// the view php loaded the page with, null for scripts that just run
export function StartPageView() {
    if (first === null) {
        first = StartFirst();
    }
    return first;
}

async function StartFirst() {
    const script = document.querySelector("script[page-script]");
    if (script === null) {
        return null;
    }

    let module;
    try {
        module = await import(/* @vite-ignore */ script.src);
    } catch (e) {
        // the script tag itself already reported it
        return null;
    }
    return await StartView(module);
}

export async function StartView(module) {
    if (module === null || module.default === undefined) {
        return null;
    }
    if (typeof module.default !== "function" || !(module.default.prototype instanceof View)) {
        console.warn("A page script's default export has to extend View, this one isn't started");
        return null;
    }

    let view = null;
    try {
        view = new module.default();
        await view.init();
    } catch (e) {
        reportError(e);
    }
    return view;
}

export function StopView(view) {
    if (view === null) {
        return;
    }
    try {
        view.destroy();
    } catch (e) {
        reportError(e);
    }
}
