import { D2 } from "../d2.js";
import { Overlay } from "./overlay.js";

// loader in a panel with text and an optional progress bar
export class LoaderPanelOverlay {
    overlay = null;
    textEl = null;
    barEl = null;
    constructor(text, showProgress = false) {
        var panel = D2.Div("panel overlay__loader-panel");
        panel.appendChild(D2.Loader(false));
        this.textEl = D2.Text("p", text);
        panel.appendChild(this.textEl);

        if (showProgress) {
            var track = D2.Div("overlay__progress");
            this.barEl = D2.Div("overlay__progress-bar");
            track.appendChild(this.barEl);
            panel.appendChild(track);
        }

        this.overlay = new Overlay(panel);
        this.overlay.allowclickoff = false;
    }

    SetText(text) {
        this.textEl.innerText = text;
    }

    // fraction is 0 to 1
    SetProgress(fraction) {
        if (this.barEl === null) {
            return;
        }
        this.barEl.style.width = Math.round(fraction * 100) + "%";
    }

    remove() {
        this.overlay.remove();
    }
}
