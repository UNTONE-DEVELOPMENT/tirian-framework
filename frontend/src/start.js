import "virtual:tirian/translations";
import "virtual:tirian/site-icons";
import { MountSiteIslands } from "virtual:tirian/islands";
import { StartPageRouter } from "virtual:tirian/page-router";
import { StartBase } from "./start-base.js";
import { Timings } from "./utils/timings.js";

// everything tirian has, made once in the site's index.js
// set the options first, then call Start()
export class Tirian {
    // { wrap }, goes to react's MountIslands
    react = {};
    // { context }, goes to svelte's MountIslands
    svelte = {};
    // scrolls the page by dragging it, see ui/dragscroll.js
    dragScroll = false;
    // { top, bottom, scroller, keep, media }, hides bars while scrolling down, see ui/hide-bars.js
    hideBars = null;

    Start() {
        const timing = new Timings("MountIslands");
        MountSiteIslands({ react: this.react, svelte: this.svelte });
        timing.End();

        StartBase();
        if (this.dragScroll === true) {
            import("./ui/dragscroll.js").then((module) => module.InitDragScroll());
        }
        if (this.hideBars !== null) {
            import("./ui/hide-bars.js").then((module) => module.InitHideBars(this.hideBars));
        }
        StartPageRouter();
    }
}
