import { InitIconFiles } from "./icon-files.js";

// <i data-lucide="check"></i> is swapped for that lucide svg, D2.LucideIcon makes these
export function InitLucideIcons() {
    InitIconFiles({ attribute: "data-lucide", folder: "lucide-icons", className: "lucide" });
}
