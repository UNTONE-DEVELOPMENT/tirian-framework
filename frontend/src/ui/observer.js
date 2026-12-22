// one observer for everything that has to pick up elements added later
const callbacks = [];
let observer = null;

// runs now, and again every time something is added to the page
export function OnPageChange(callback) {
    callback();
    callbacks.push(callback);

    if (observer === null) {
        observer = new MutationObserver(() => {
            for (const run of callbacks) {
                run();
            }
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }
}
