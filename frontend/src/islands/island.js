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
        el.islandProps = JSON.parse(json.textContent);
        json.remove();
    }

    // set by D2.Island, or from the json above
    if (el.islandProps) {
        Object.assign(props, el.islandProps);
    }

    let extraProps = el.getAttribute("props");
    if (extraProps) {
        extraProps = JSON.parse(extraProps);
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

// adapter: { mount(el, Component, props) returns a handle, unmount(handle) }
export function DefineIsland(tag, modules, adapter) {
    const components = new Map();
    for (const key of Object.keys(modules)) {
        components.set(IslandName(key), modules[key]);
    }

    const handles = new Map();

    class Island extends HTMLElement {
        async connectedCallback() {
            const key = this.getAttribute("island");
            const props = ReadProps(this);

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
                ShowError(this, key, e);
                return;
            }

            if (!this.isConnected) {
                return;
            }

            handles.set(this, adapter.mount(this, Component, props));
        }

        disconnectedCallback() {
            if (!handles.has(this)) {
                return;
            }
            adapter.unmount(handles.get(this));
            handles.delete(this);
        }
    }

    if (customElements.get(tag) === undefined) {
        customElements.define(tag, Island);
    }
    return Island;
}
