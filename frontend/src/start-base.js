import "./css/vars.css";
import "./css/toasts.css";
import "./css/overlay.css";
import "./css/debug.css";
import "./css/orderable.css";
import "./css/otabs.css";
import "./css/dropdown.css";
import "./css/brand-icons.css";
import "./icons/tirian.css";
// bundlers drop it when only D2.Dropdown is used, nothing imports it by name then
import "./elements/searchable-dropdown.js";
import { InitDebugPanel } from "./ui/debug-panel.js";
import { InitTooltips } from "./ui/tooltips.js";
import { InitBrandIcons } from "./ui/brand-icons.js";
import { InitOTabs } from "./ui/otabs.js";
import { InitDropdowns } from "./ui/dropdown.js";
import { InitLightbox } from "./ui/lightbox.js";

// everything but the islands and the site's own icons, the admin only wants this part
export function StartBase() {
    InitDebugPanel();
    InitTooltips();
    InitBrandIcons();
    InitOTabs();
    InitDropdowns();
    InitLightbox();
}
