import { mount, unmount } from "svelte";
import { DefineIsland } from "../islands/island.js";

// context: a Map handed to every island, read with getContext
export function MountIslands(modules, { context = null } = {}) {
    return DefineIsland("svelte-island", modules, {
        mount(el, Component, props) {
            const options = { target: el, props };
            if (context !== null) {
                options.context = context;
            }
            return mount(Component, options);
        },
        unmount(component) {
            unmount(component);
        },
    });
}
