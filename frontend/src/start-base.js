import "./css/vars.css";
import "./css/toasts.css";
import "./css/overlay.css";
import "./css/dev-tools.css";
import "./css/orderable.css";
import "./css/otabs.css";
import "./css/dropdown.css";
import "./css/brand-icons.css";
import "./css/pagination-el.css";
import "./icons/tirian.css";
// bundlers drop it when only D2.Dropdown is used, nothing imports it by name then
import "./elements/searchable-dropdown.js";
// so it works from html without importing it
import "./elements/pagination-el.js";
import { InitDevTools } from "./ui/dev-tools.js";
import { InitTooltips } from "./ui/tooltips.js";
import { InitTimeElements } from "./ui/time-elements.js";
import { InitBrandIcons } from "./ui/brand-icons.js";
import { InitOTabs } from "./ui/otabs.js";
import { InitDropdowns } from "./ui/dropdown.js";
import { InitLightbox } from "./ui/lightbox.js";
import { InitLazyLoad } from "./ui/lazyload.js";
import { InitAutosize } from "./ui/autosize.js";
import { StartPageView } from "./page/view.js";
import { cleanExpiredCache } from "./utils/indexeddb.js";
import { Timings } from "./utils/timings.js";

const assetWait = new Timings("WaitingForAssets");
window.addEventListener("load", () => {
    assetWait.End();
});

// everything but the islands and the site's own icons, the admin only wants this part
export function StartBase() {
    const timing = new Timings("StartBase");
    InitDevTools();
    InitTooltips();
    InitTimeElements();
    InitBrandIcons();
    InitOTabs();
    InitDropdowns();
    InitLightbox();
    InitLazyLoad();
    InitAutosize();
    // last, so tabs and the rest are there when it starts
    StartPageView();
    timing.End();
    cleanExpiredCache(); // this is async but who gives a shit!
}
