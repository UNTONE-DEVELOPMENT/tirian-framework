import "virtual:tirian/site-icons";
import { MountSiteIslands } from "virtual:tirian/islands";
import { StartBase } from "./start-base.js";

// sets up everything tirian has, called once in the site's index.js
// react: { wrap } and svelte: { context } go to that framework's MountIslands
export function StartTirian({ react = {}, svelte = {} } = {}) {
    MountSiteIslands({ react, svelte });
    StartBase();
}
