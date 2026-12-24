import { D2 } from "../d2.js";

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"]), [contenteditable="true"]';
const FIELDS = 'input:not([disabled]):not([type="hidden"]):not([type="file"]), textarea:not([disabled]), select:not([disabled]), [contenteditable="true"]';

// things that look focusable but can't actually be used right now
function IsUsable(el) {
    if (el.classList.contains("disabled")) return false;
    if (el.closest("[inert], [aria-hidden=\"true\"]")) return false;
    if (el.getClientRects().length === 0) return false;
    return getComputedStyle(el).visibility !== "hidden";
}

let keysInstalled = false;

function InstallKeys() {
    if (keysInstalled) {
        return;
    }
    keysInstalled = true;

    // esc closes the top overlay only, tab stays inside it
    document.addEventListener("keydown", (e) => {
        if (e.key !== "Escape" && e.key !== "Tab") return;

        // a lightbox on top closes itself first, and the bug reporter's section picker sits above everything
        if (document.querySelector(".pswp, .bug-report-overlay") !== null) return;

        const top = Overlay.top();
        if (!top) return;

        if (e.key === "Tab") {
            top.trapTab(e);
            return;
        }

        if (!top.dismissable) return;

        e.preventDefault();
        top.dismiss();
    });
}

export class Overlay {
    // every open overlay, newest last, so esc closes the top one
    static open = [];

    static byElement = new WeakMap();
    static watcher = null;
    static strings = {
        close: "Close",
    };

    overlay = null;
    // esc and clicking the backdrop close it, pass {dismissable: false} for anything that needs an answer
    dismissable = true;
    // runs as soon as it starts closing, whether that's a click off, esc or remove()
    onremove = () => {};
    // only when the visitor closed it, after onremove
    onDismiss = null;
    opener = null;
    cleanedUp = false;
    pressedBackdrop = false;

    constructor(element, hpos = "center", vpos = "center", closeable = false, options = {}) {
        InstallKeys();
        this.overlay = document.createElement("div");
        this.overlay.classList.add("overlay");
        this.overlay.classList.add("hpos-" + hpos);
        this.overlay.classList.add("vpos-" + vpos);
        this.overlay.tabIndex = -1;
        this.overlay.setAttribute("role", "dialog");
        this.overlay.setAttribute("aria-modal", "true");

        this.dismissable = options.dismissable !== false;
        this.onDismiss = options.onDismiss || null;
        this.opener = document.activeElement;
        Overlay.open.push(this);
        Overlay.byElement.set(this.overlay, this);
        Overlay.watch();

        if (closeable) {
            const closeBtn = D2.Custom("button", "close-btn");
            closeBtn.type = "button";
            closeBtn.setAttribute("aria-label", Overlay.strings.close);
            closeBtn.appendChild(D2.TirianIcon("close"));
            closeBtn.addEventListener("click", () => this.dismiss());
            this.overlay.appendChild(closeBtn);
        }

        // only a press that started on the backdrop counts, so dragging a text selection out of a modal doesn't close it
        this.overlay.addEventListener("mousedown", (e) => {
            this.pressedBackdrop = e.target === this.overlay;
        });
        this.overlay.addEventListener("click", (e) => {
            if (e.target !== this.overlay || !this.pressedBackdrop) return;
            this.pressedBackdrop = false;
            if (this.dismissable) this.dismiss();
        });

        this.overlay.appendChild(element);
        document.body.appendChild(this.overlay);

        // content is often added right after the constructor, so wait a beat
        setTimeout(() => this.focusFirst(), 50);
    }

    // anything removing the element directly still gets cleaned up
    static watch() {
        if (Overlay.watcher) return;

        Overlay.watcher = new MutationObserver((mutations) => {
            for (const mutation of mutations) {
                for (const node of mutation.removedNodes) {
                    const overlay = Overlay.byElement.get(node);
                    // moving it to the end of the body isn't removing it
                    if (overlay && !node.isConnected) overlay.cleanup();
                }
            }
        });
        Overlay.watcher.observe(document.body, { childList: true });
    }

    static top() {
        Overlay.open = Overlay.open.filter(o => o.overlay.isConnected && !o.overlay.classList.contains("overlay-close"));
        return Overlay.open[Overlay.open.length - 1];
    }

    // the first field, or whatever was marked autofocus, or the overlay itself so tab starts inside it
    focusFirst() {
        if (Overlay.top() !== this) return;

        const active = document.activeElement;
        if (active !== this.overlay && this.overlay.contains(active)) return;

        let target = [...this.overlay.querySelectorAll("[autofocus]")].find(IsUsable);
        if (!target) {
            target = [...this.overlay.querySelectorAll(FIELDS)].find(IsUsable);
        }
        if (!target) target = this.overlay;

        target.focus({ preventScroll: true });
    }

    focusable() {
        return [...this.overlay.querySelectorAll(FOCUSABLE)].filter(IsUsable);
    }

    // keeps tab inside the overlay
    trapTab(e) {
        let active = document.activeElement;

        // open dropdowns sit on the body, not in the overlay, so tab around inside them,
        // and when tabbing out close it and carry on from its button
        let openDropdown = null;
        if (active !== null) {
            openDropdown = active.closest(".jsdropdown-open");
        }
        if (openDropdown !== null) {
            const dropdownItems = [...openDropdown.querySelectorAll(FOCUSABLE)].filter(IsUsable);
            const leavingForward = !e.shiftKey && active === dropdownItems[dropdownItems.length - 1];
            const leavingBack = e.shiftKey && active === dropdownItems[0];
            if (dropdownItems.length > 0 && !leavingForward && !leavingBack) return;

            if (openDropdown.dropdown) openDropdown.dropdown.close();
            active = document.activeElement;
        }

        const items = this.focusable();
        if (items.length === 0) {
            e.preventDefault();
            this.overlay.focus({ preventScroll: true });
            return;
        }

        const first = items[0];
        const last = items[items.length - 1];
        const inside = active !== this.overlay && this.overlay.contains(active);

        if (!inside) {
            e.preventDefault();
            if (e.shiftKey) {
                last.focus();
            } else {
                first.focus();
            }
        } else if (e.shiftKey && active === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && active === last) {
            e.preventDefault();
            first.focus();
        }
    }

    // runs once, however the overlay went away
    cleanup() {
        if (this.cleanedUp) return;
        this.cleanedUp = true;

        Overlay.open = Overlay.open.filter(o => o !== this);
        this.onremove();

        // give focus back to what opened this, unless something else already took it
        const opener = this.opener;
        if (!opener || !opener.isConnected || typeof opener.focus !== "function") return;

        const active = document.activeElement;
        if (!active || active === document.body || this.overlay.contains(active)) {
            opener.focus({ preventScroll: true });
        }
    }

    remove() {
        this.cleanup();
        this.overlay.classList.add("overlay-close");
        // nothing in it can be pressed again while it fades
        this.overlay.inert = true;
        setTimeout(() => {
            this.overlay.remove();
        }, 500);
    }

    // closed by the user (esc, backdrop, close button) instead of by the code that opened it
    dismiss() {
        if (this.cleanedUp) return;
        this.remove();
        if (this.onDismiss) this.onDismiss();
    }
}

// the page router is loading another page, whatever was open belonged to this one
window.addEventListener("tirian:page-leave", () => {
    for (const overlay of [...Overlay.open]) {
        if (overlay.overlay.isConnected) {
            overlay.remove();
        }
    }
});

export class ModalButton {
    text = "";
    callback = () => {};
    style = "";
    focused = false;

    // style is extra button classes (cta, danger), focused makes it the one tab and enter start on
    constructor(text, callback, options = {}) {
        this.text = text;
        this.callback = callback;
        this.style = options.style || "";
        this.focused = options.focused === true;
    }
}

export class ModalIcon {
    name = "";
    colour = "";
    constructor(name, colour = "#ffffff") {
        this.name = name;
        this.colour = colour;
    }
}

export class Modal {
    title;
    description;
    buttons;
    overlay;
    constructor(title, description, buttons, icon = null, options = {}) {
        this.title = title;
        this.description = description;
        this.buttons = buttons;

        var inner = D2.Div("basic-modal");
        var eltitle = D2.Text("h1", title);
        var eldesc = D2.Text("h3", description);

        inner.appendChild(eltitle);
        inner.appendChild(eldesc);

        var elbuttons = D2.Div("buttons");

        for (let button of buttons) {
            var elbutton = D2.Button(button.text, button.style);
            elbutton.autofocus = button.focused;
            elbutton.addEventListener("click", button.callback);
            elbuttons.appendChild(elbutton);
        }
        inner.appendChild(elbuttons);

        if (icon != null) {
            var elicon = D2.Div("icon");
            var eliconInner = D2.Icon(icon.name);
            elicon.appendChild(eliconInner);
            inner.prepend(elicon);
            elicon.style = "--col: " + icon.colour;
        }

        this.overlay = new Overlay(inner, "center", "center", false, options);
    }

    close() {
        this.overlay.remove();
    }
}
