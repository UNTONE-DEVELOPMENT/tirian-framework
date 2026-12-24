// ported from anthera (frontend/src/js/views/me_edit/inputs/colour-picker.js)

import { D2 } from "../d2.js";
import { Dropdown } from "./dropdown.js";
import "../css/colour-picker.css";

// iro is only downloaded once someone opens a colour picker
let loading = null;

function Load() {
    if (loading === null) {
        loading = import("@jaames/iro").then((module) => module.default);
    }
    return loading;
}

// #rgb or #rrggbb, with or without the #, comes back as lowercase #rrggbb. null for anything else
function ParseHex(text) {
    const match = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(text).trim());
    if (match === null) {
        return null;
    }
    let hex = match[1].toLowerCase();
    if (hex.length === 3) {
        hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
    }
    return "#" + hex;
}

export class ColourPicker {
    static strings = {
        hex: "Hex",
    };

    constructor(button, value, onChange) {
        this.button = button;
        this.value = ParseHex(value) || "#ffffff";
        this.onChange = onChange;
        this.iro = null;
        this.silent = false;
        this.destroyed = false;

        this.panel = D2.CustomPlus("div", "colour-picker-dropdown dropdown-content", {
            "dropdown": "",
            "dropdown-pos": "bottom start",
        }, () => {
            this.host = D2.Div("colour-picker-widget");
            this.hexRow = D2.Div("colour-picker-hex", () => {
                D2.Text("p", ColourPicker.strings.hex);
                this.input = D2.Input("", "text", this.value);
            });
        });
        this.input.setAttribute("aria-label", ColourPicker.strings.hex);
        document.body.appendChild(this.panel);

        this.input.addEventListener("change", () => this.commit());
        this.input.addEventListener("keydown", (e) => {
            if (e.key !== "Enter") return;
            e.preventDefault();
            this.commit();
        });

        this.dropdown = new Dropdown(this.panel, button);
        this.panel.addEventListener("open", () => this.mount());

        this.onPageChange = () => {
            if (!this.button.isConnected) {
                this.destroy();
            }
        };
        window.addEventListener("tirian:page-change", this.onPageChange);
    }

    // iro is only actually mounted once the dropdown is opened for the first
    // time - creating it eagerly for every colour input on the page would be
    // wasteful, most of them never get opened in a given editing session
    async mount() {
        const iro = await Load();
        if (this.destroyed || this.iro !== null) return;

        this.iro = new iro.ColorPicker(this.host, {
            width: 240,
            color: this.value,
            layout: [
                { component: iro.ui.Box },
                {
                    component: iro.ui.Slider,
                    options: { sliderType: "hue" },
                },
            ],
        });

        this.iro.on("color:change", (colour) => {
            if (this.silent) return;
            this.value = colour.hexString;
            this.input.value = this.value;
            this.onChange(this.value);
        });
    }

    // sets the colour from outside without calling back
    setValue(value) {
        const hex = ParseHex(value);
        if (hex === null) return;

        this.value = hex;
        this.input.value = hex;
        if (this.iro !== null) {
            this.silent = true;
            this.iro.color.hexString = hex;
            this.silent = false;
        }
    }

    // something the visitor typed, false when it isn't a colour
    pick(text) {
        const hex = ParseHex(text);
        if (hex === null) {
            return false;
        }
        this.setValue(hex);
        this.onChange(this.value);
        return true;
    }

    commit() {
        if (!this.pick(this.input.value)) {
            this.input.value = this.value;
        }
    }

    // focusInput false keeps focus wherever it is
    open(focusInput = true) {
        if (this.destroyed) return;
        this.dropdown.open(focusInput);
    }

    close() {
        this.dropdown.close();
    }

    destroy() {
        if (this.destroyed) return;
        this.destroyed = true;

        window.removeEventListener("tirian:page-change", this.onPageChange);
        this.dropdown.destroy();
        if (this.button.getAttribute("dropdown-button") === this.dropdown.id) {
            this.button.removeAttribute("dropdown-button");
        }
        this.panel.remove();
    }
}
