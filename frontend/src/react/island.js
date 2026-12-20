import { createRoot } from "react-dom/client";
import { createElement } from "react";

const roots = new Map();

// island name from the glob keys, "./components/islands/forms/Login.jsx" -> "forms/Login"
function islandName(key) {
    let name = key;
    const marker = name.lastIndexOf("islands/");
    if (marker > -1) {
        name = name.slice(marker + "islands/".length);
    }
    name = name.replace(/^\.\//, "");
    return name.replace(/\.(jsx|tsx|js)$/, "");
}

export function MountIslands(modules, { wrap = null } = {}) {
    const components = new Map();
    for (const key of Object.keys(modules)) {
        components.set(islandName(key), modules[key]);
    }

    class ReactIsland extends HTMLElement {
        async connectedCallback() {
            const key = this.getAttribute("island");
            const props = {};

            // set by php's ReactIsland tag, kept on the element so moving the island doesn't lose it
            const json = this.querySelector(':scope > script[type="application/json"]');
            if (json) {
                this.islandProps = JSON.parse(json.textContent);
                json.remove();
            }

            // set by CreateIsland, or from the json above
            if (this.islandProps) {
                Object.assign(props, this.islandProps);
            }

            let extraProps = this.getAttribute("props");
            if (extraProps) {
                extraProps = JSON.parse(extraProps);
                for (let prop in extraProps) {
                    props[prop] = extraProps[prop];
                }
            }

            let Component;
            try {
                let loaded = components.get(key);
                if (typeof loaded === "undefined") {
                    throw new Error("no island found for " + key);
                }
                // lazy globs give functions, eager globs give the module itself
                if (typeof loaded === "function") {
                    loaded = await loaded();
                }
                Component = loaded.default;
            } catch (e) {
                console.warn(`no island found for "${key}"`);
                this.innerHTML = `<div>no island found for ${key} or:</div>`;
                let pre = document.createElement("pre");
                pre.innerText = "message: " + e.message + "\nstack: " + e.stack;
                console.error(e);
                this.appendChild(pre);
                return;
            }

            if (!this.isConnected) {
                return;
            }

            let tree = createElement(Component, props);
            if (wrap !== null) {
                tree = wrap(tree);
            }

            const root = createRoot(this);
            root.render(tree);
            roots.set(this, root);
        }

        disconnectedCallback() {
            roots.get(this)?.unmount();
            roots.delete(this);
        }
    }

    if (customElements.get("react-island") === undefined) {
        customElements.define("react-island", ReactIsland);
    }
    return ReactIsland;
}

// js side of php's react island tag, props go straight onto the element so they don't need to be json
export function CreateIsland(name, props = {}, className = "") {
    const island = document.createElement("react-island");
    island.setAttribute("island", name);
    if (className) island.className = className;
    // before it's inserted, connectedCallback reads these
    island.islandProps = props;
    return island;
}
