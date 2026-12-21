import { createRoot } from "react-dom/client";
import { createElement } from "react";
import { DefineIsland } from "../islands/island.js";

export function MountIslands(modules, { wrap = null } = {}) {
    return DefineIsland("react-island", modules, {
        mount(el, Component, props) {
            let tree = createElement(Component, props);
            if (wrap !== null) {
                tree = wrap(tree);
            }

            const root = createRoot(el);
            root.render(tree);
            return root;
        },
        unmount(root) {
            root.unmount();
        },
    });
}
