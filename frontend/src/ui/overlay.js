import { D2 } from "../d2.js";

let escapeInstalled = false;

function installEscape() {
    if (escapeInstalled) {
        return;
    }
    escapeInstalled = true;

    // esc closes the top overlay, same rules as clicking off it
    document.addEventListener("keydown", (e) => {
        if (e.key !== "Escape") return;

        // a lightbox on top closes itself first
        if (document.querySelector(".pswp") !== null) return;

        // Modal.close() removes the element directly, so drop anything that's already gone
        Overlay.open = Overlay.open.filter(o => o.overlay.isConnected && !o.overlay.classList.contains("overlay-close"));

        let top = Overlay.open[Overlay.open.length - 1];
        if (!top || !top.allowclickoff) return;

        e.preventDefault();
        top.remove();
    });
}

export class Overlay {
    // every open overlay, newest last, so esc closes the top one
    static open = [];

    overlay = null;
    allowclickoff = true;
    // runs as soon as it starts closing, whether that's a click off, esc or remove()
    onremove = () => {};
    constructor(element, hpos = "center", vpos = "center") {
        installEscape();
        Overlay.open.push(this);
        this.overlay = document.createElement("div");
        this.overlay.classList.add("overlay");
        this.overlay.classList.add("hpos-" + hpos);
        this.overlay.classList.add("vpos-" + vpos);
        this.overlay.appendChild(element);
        document.body.appendChild(this.overlay);

        this.overlay.addEventListener("click", (e) => {
            if (e.target == this.overlay && this.allowclickoff) this.remove();
        });
    }

    remove() {
        Overlay.open = Overlay.open.filter(o => o !== this);
        this.onremove();
        this.overlay.classList.add("overlay-close");
        setTimeout(() => {
            this.overlay.remove();
        }, 500);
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
    constructor(text, callback) {
        this.text = text;
        this.callback = callback;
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
    constructor(title, description, buttons, icon = null) {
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
            var elbutton = D2.Button(button.text);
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

        this.overlay = new Overlay(inner);
    }

    close() {
        this.overlay.overlay.remove();
    }
}
