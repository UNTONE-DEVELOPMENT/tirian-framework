import "virtual:tirian/translations";
import "virtual:tirian/site-icons";
import { MountSiteIslands } from "virtual:tirian/islands";
import { StartPageRouter } from "virtual:tirian/page-router";
import { StartBase } from "./start-base.js";
import { Timings } from "./utils/timings.js";

// sets up everything tirian has, called once in the site's index.js
// react: { wrap } and svelte: { context } go to that framework's MountIslands
export function StartTirian({ react = {}, svelte = {} } = {}) {
    const timing = new Timings("MountIslands");
    MountSiteIslands({ react, svelte });
    timing.End();

    StartBase();
    StartPageRouter();
}
