import { ReadObjects } from "../objects/index.js";

// shared by every <x-island> element, the framework adapters only mount and unmount

// island name from the glob keys, "./JS/Islands/Forms/Login.jsx" -> "Forms/Login"
export function IslandName(key) {
    let name = key;
    const marker = name.toLowerCase().lastIndexOf("islands/");
    if (marker > -1) {
        name = name.slice(marker + "islands/".length);
    }
    name = name.replace(/^\.\//, "");
    return name.replace(/\.(jsx|tsx|js|ts|svelte)$/, "");
}

function ReadProps(el) {
    const props = {};

    // set by View::Island, kept on the element so moving the island doesn't lose it
    const json = el.querySelector(':scope > script[type="application/json"]');
    if (json) {
        el.islandProps = ReadObjects(JSON.parse(json.textContent));
        json.remove();
    }

    // set by D2.Island, or from the json above
    if (el.islandProps) {
        Object.assign(props, el.islandProps);
    }

    let extraProps = el.getAttribute("props");
    if (extraProps) {
        extraProps = ReadObjects(JSON.parse(extraProps));
        for (let prop in extraProps) {
            props[prop] = extraProps[prop];
        }
    }
    return props;
}

function ShowError(el, key, e) {
    console.warn(`no island found for "${key}"`);
    console.error(e);
    el.innerHTML = `<div>no island found for ${key} or:</div>`;
    let pre = document.createElement("pre");
    pre.innerText = "message: " + e.message + "\nstack: " + e.stack;
    el.appendChild(pre);
}

// tag => its components, so MountIslands can add a second folder next to the site's own
const defined = new Map();

// adapter: { mount(el, Component, props) returns a handle, unmount(handle) }
export function DefineIsland(tag, modules, adapter) {
    let components = defined.get(tag);
    if (components === undefined) {
        components = new Map();
        defined.set(tag, components);
    }
    for (const key of Object.keys(modules)) {
        components.set(IslandName(key), { module: modules[key], adapter });
    }

    if (customElements.get(tag) !== undefined) {
        return customElements.get(tag);
    }

    const handles = new Map();

    class Island extends HTMLElement {
        connectedCallback() {
            // left behind on the old page, see page-router/persist.js
            if (this.hasAttribute("island-copy")) {
                return;
            }
            // the page router waits for this before it shows a page
            this.islandReady = this.mountIsland();
        }

        // moveBefore keeps everything running, so there's nothing to do
        connectedMoveCallback() {
        }

        async mountIsland() {
            const key = this.getAttribute("island");
            const props = ReadProps(this);

            // islands already on the page start during define, let the rest of index.js add its folders first
            await Promise.resolve();

            let Component;
            let islandAdapter;
            try {
                const found = components.get(key);
                if (typeof found === "undefined") {
                    throw new Error("no island found for " + key);
                }
                islandAdapter = found.adapter;
                let loaded = found.module;
                // lazy globs give functions, eager globs give the module itself
                if (typeof loaded === "function") {
                    loaded = await loaded();
                }
                Component = loaded.default;
            } catch (e) {
                ShowError(this, key, e);
                return;
            }

            if (!this.isConnected) {
                return;
            }

            const handle = islandAdapter.mount(this, Component, props);
            handles.set(this, { handle, adapter: islandAdapter });
        }

        disconnectedCallback() {
            if (!handles.has(this)) {
                return;
            }
            const mounted = handles.get(this);
            mounted.adapter.unmount(mounted.handle);
            handles.delete(this);
        }
    }

    customElements.define(tag, Island);
    return Island;
}
