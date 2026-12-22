import { InitIconFiles } from "./icon-files.js";

const extra = {};

// for icons simple-icons doesn't have, svg is the whole <svg> element as a string
export function AddBrandIcon(name, svg) {
    extra[name] = svg;
}

// <i brand="github"></i> is swapped for that simple-icons svg
export function InitBrandIcons() {
    InitIconFiles({ attribute: "brand", folder: "brand-icons", className: "brand-icon", extra });
}
