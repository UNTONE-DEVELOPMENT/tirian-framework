import { D2 } from "../d2.js";
import { Overlay } from "./overlay.js";

export class LoaderOverlay {
    overlay = null;
    constructor(text) {
        var outer = D2.Div("overlay__loader");
        outer.appendChild(D2.Loader(false));
        outer.appendChild(D2.Text("p", text));
        this.overlay = new Overlay(outer);
        this.overlay.allowclickoff = false;
    }

    remove() {
        this.overlay.remove();
    }
}
