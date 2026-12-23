// one observer for everything that has to pick up elements added later
const callbacks = [];
let observer = null;

// for when it can't wait for the observer, a page's view expects its tabs to work already
export function RunPageChange() {
    for (const run of callbacks) {
        run();
    }
}

// runs now, and again every time something is added to the page
export function OnPageChange(callback) {
    callback();
    callbacks.push(callback);

    if (observer === null) {
        observer = new MutationObserver(RunPageChange);
        observer.observe(document.body, { childList: true, subtree: true });
    }
}
