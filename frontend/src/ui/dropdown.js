import { D2 } from "../d2.js";
import { OnPageChange } from "./observer.js";

// floating-ui is only downloaded once a page actually has a dropdown
let floating = null;
let loading = null;

function Load() {
    if (loading === null) {
        loading = import("@floating-ui/dom").then((module) => {
            floating = module;
        });
    }
    return loading;
}

// every dropdown that's open right now
const opened = new Set();
let clickOffLayer = null;

export function CloseDropdowns() {
    for (const dropdown of opened) {
        dropdown.close();
    }
}

function installClosing() {
    if (clickOffLayer !== null) {
        return;
    }
    clickOffLayer = D2.Div("jsdropdown-clickoff-layer jsdropdown-clickoff-layer-closed");
    document.body.appendChild(clickOffLayer);
    clickOffLayer.addEventListener("click", CloseDropdowns);

    // the page router is loading another page, a link in a dropdown shouldn't leave it open
    window.addEventListener("tirian:page-leave", CloseDropdowns);

    // capture, so esc inside a modal closes the dropdown and leaves the modal open
    document.addEventListener("keydown", (e) => {
        if (e.key !== "Escape" || opened.size === 0) return;

        e.preventDefault();
        e.stopPropagation();
        CloseDropdowns();
    }, true);
}

export class Dropdown {
    constructor(dropdownEl, buttonEl = null) {
        installClosing();
        Load();

        if (dropdownEl.dropdown instanceof Dropdown) {
            dropdownEl.dropdown.destroy();
        }
        dropdownEl.setAttribute("jsdr-init", "");
        dropdownEl.dropdown = this;

        this.dropdown = dropdownEl;
        this.buttons = new Set();
        this.keyButtons = new Set();
        this.isOpen = false;
        this.clickedButton = null;
        this.openedByKey = false;
        this.bodyClickHandler = null;
        this.originalParent = null;
        this.originalNextSibling = null;
        this.stopAutoUpdate = null;

        this.id = dropdownEl.getAttribute("dropdown");
        if (!this.id) {
            this.id = Math.floor(Math.random() * 9_000_000) + "s";
            dropdownEl.setAttribute("dropdown", this.id);
        }

        this.toggle = this.toggle.bind(this);
        this.onKey = this.onKey.bind(this);
        this.open = this.open.bind(this);
        this.close = this.close.bind(this);
        this.onClick = this.onClick.bind(this);

        if (buttonEl !== null) {
            this.addButton(buttonEl);
        }
        document.querySelectorAll(`[dropdown-button="${this.id}"]`).forEach((button) => {
            this.addButton(button);
        });

        this.dropdown.setAttribute("aria-hidden", "true");
        this.dropdown.inert = true;
        this.dropdown.addEventListener("click", this.onClick);
    }

    addButton(button) {
        if (this.buttons.has(button)) return;
        this.buttons.add(button);

        if (!button.hasAttribute("dropdown-button")) {
            button.setAttribute("dropdown-button", this.id);
        }
        button.setAttribute("jsdr-button-init", "");
        button.addEventListener("click", this.toggle);

        // a div or a link without an href can't be reached with tab by itself
        if (!button.matches("a[href], button, input, select, textarea, [tabindex]")) {
            button.tabIndex = 0;
            button.setAttribute("role", "button");
            button.addEventListener("keydown", this.onKey);
            this.keyButtons.add(button);
        }
    }

    // the button that was clicked, or the first visible one when it's opened from js
    getButton() {
        if (this.clickedButton !== null && this.clickedButton.isConnected) {
            return this.clickedButton;
        }
        for (const button of this.buttons) {
            if (button.offsetParent !== null) {
                return button;
            }
        }
        for (const button of this.buttons) {
            return button;
        }
        return null;
    }

    hasRelativePositionedAncestor() {
        let el = this.dropdown.parentElement;
        while (el && el !== document.body) {
            const style = window.getComputedStyle(el);
            if (style.position === "relative") return true;
            el = el.parentElement;
        }
        return false;
    }

    stopPositioning() {
        if (this.stopAutoUpdate !== null) {
            this.stopAutoUpdate();
            this.stopAutoUpdate = null;
        }
    }

    async position() {
        const button = this.getButton();
        if (button === null) return;

        let placement = this.dropdown.getAttribute("dropdown-pos") || "bottom-start";
        if (placement.includes(" ")) {
            const [vertical, horizontal] = placement.split(" ");
            let side = "start";
            if (horizontal === "right") {
                side = "end";
            }
            placement = `${vertical}-${side}`;
        }

        this.dropdown.style.position = "absolute";
        this.dropdown.style.top = "0";
        this.dropdown.style.left = "0";

        if (floating === null) {
            // would flash in the corner of the page otherwise
            this.dropdown.style.visibility = "hidden";
            await Load();
            this.dropdown.style.visibility = "";
            if (!this.isOpen) return;
        }

        const update = () => {
            // button's gone (eg. component unmounted), don't leave this floating on the body
            if (!button.isConnected) {
                this.close();
                return;
            }
            floating.computePosition(button, this.dropdown, {
                placement,
                middleware: [floating.offset(4), floating.flip(), floating.shift({ padding: 8 })],
            }).then(({ x, y }) => {
                if (!this.isOpen) return;
                this.dropdown.style.left = `${x}px`;
                this.dropdown.style.top = `${y}px`;
            });
        };

        this.stopPositioning();
        this.stopAutoUpdate = floating.autoUpdate(button, this.dropdown, update);
    }

    // focusInput false keeps focus wherever it is (e.g. the user is typing in the field that opened it)
    open(focusInput = true) {
        if (this.isOpen) return;

        CloseDropdowns();

        this.isOpen = true;
        opened.add(this);
        this.dropdown.inert = false;

        // open dropdowns go on the body so panels can't cover them, dropdown-inline opts out
        let shouldMove = true;
        if (this.dropdown.hasAttribute("dropdown-inline")) {
            shouldMove = window.innerWidth < 800 && this.hasRelativePositionedAncestor();
        }

        if (shouldMove && this.dropdown.parentNode !== document.body) {
            this.originalParent = this.dropdown.parentNode;
            this.originalNextSibling = this.dropdown.nextSibling;
            document.body.appendChild(this.dropdown);
        }

        if (this.dropdown.hasAttribute("open-layer") || window.innerWidth < 800) {
            // an inline one can be inside something lower than the layer, so only go on top for the others
            const onBody = this.dropdown.parentNode === document.body;
            clickOffLayer.classList.toggle("jsdropdown-clickoff-layer-top", onBody);
            clickOffLayer.classList.remove("jsdropdown-clickoff-layer-closed");
        } else {
            this.bodyClickHandler = (e) => {
                if (!e.target.closest("[dropdown]") && !e.target.closest("[dropdown-button]")) {
                    this.close();
                }
            };
            document.body.addEventListener("click", this.bodyClickHandler);
        }

        this.dropdown.classList.add("jsdropdown-open");
        this.dropdown.setAttribute("aria-hidden", "false");
        this.buttons.forEach((button) => button.classList.add("jsdropdown-button-active"));

        this.dropdown.dispatchEvent(new Event("open"));

        this.position().then(() => {
            let input = this.dropdown.querySelector("input");
            // the dropdown can be somewhere else in the page, tab wouldn't get there from the button
            if (input === null && this.openedByKey) {
                input = this.dropdown.querySelector("a[href], button, [tabindex]");
            }
            if (this.isOpen && focusInput && input !== null) {
                input.focus({ preventScroll: true });
            }
        });
    }

    close() {
        if (!this.isOpen) return;

        this.isOpen = false;
        this.openedByKey = false;
        opened.delete(this);
        this.stopPositioning();

        const hadFocus = this.dropdown.contains(document.activeElement);
        const button = this.getButton();
        this.clickedButton = null;

        clickOffLayer.classList.add("jsdropdown-clickoff-layer-closed");

        this.dropdown.classList.remove("jsdropdown-open");
        this.dropdown.setAttribute("aria-hidden", "true");
        this.dropdown.inert = true;
        this.dropdown.dispatchEvent(new Event("close"));

        if (hadFocus && button !== null) {
            button.focus({ preventScroll: true });
        }
        this.buttons.forEach((btn) => btn.classList.remove("jsdropdown-button-active"));

        if (this.bodyClickHandler !== null) {
            document.body.removeEventListener("click", this.bodyClickHandler);
            this.bodyClickHandler = null;
        }

        if (this.originalParent !== null) {
            // the element after it can be gone by now
            if (this.originalNextSibling !== null && this.originalNextSibling.parentNode === this.originalParent) {
                this.originalParent.insertBefore(this.dropdown, this.originalNextSibling);
            } else {
                this.originalParent.appendChild(this.dropdown);
            }
            this.originalParent = null;
            this.originalNextSibling = null;
        }
    }

    // for dropdowns that go away with their page (eg. a react component unmounting)
    destroy() {
        this.close();
        this.buttons.forEach((button) => {
            button.removeEventListener("click", this.toggle);
            button.removeAttribute("jsdr-button-init");
        });
        this.buttons.clear();
        this.keyButtons.forEach((button) => {
            button.removeEventListener("keydown", this.onKey);
            button.removeAttribute("tabindex");
            button.removeAttribute("role");
        });
        this.keyButtons.clear();
        this.dropdown.removeEventListener("click", this.onClick);
        this.dropdown.dropdown = null;
    }

    toggle(e) {
        if (e) e.stopPropagation();
        if (this.isOpen) {
            this.close();
            return;
        }
        if (e) {
            this.clickedButton = e.currentTarget;
        }
        this.open();
    }

    onKey(e) {
        if (e.key !== "Enter" && e.key !== " ") return;
        if (e.target !== e.currentTarget) return;

        e.preventDefault();
        this.openedByKey = true;
        this.toggle(e);
    }

    onClick(e) {
        if (e.target.closest("[dropdown-close]")) {
            this.close();
        }
    }
}

function Apply() {
    document.querySelectorAll("[dropdown]:not([jsdr-init])").forEach((dropdownEl) => {
        new Dropdown(dropdownEl);
    });

    // buttons that were added after their dropdown
    document.querySelectorAll("[dropdown-button]:not([jsdr-button-init])").forEach((button) => {
        const dropdownEl = document.querySelector(`[dropdown="${button.getAttribute("dropdown-button")}"]`);
        if (dropdownEl !== null && dropdownEl.dropdown instanceof Dropdown) {
            dropdownEl.dropdown.addButton(button);
        }
    });
}

// every dropdown="id" opens from its dropdown-button="id", including ones added later
export function InitDropdowns() {
    OnPageChange(Apply);
}
