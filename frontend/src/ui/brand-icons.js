// <i brand="github"></i> is swapped for that simple-icons svg, including elements added later
// each icon is its own file in /dist/brand-icons, copied there by tirian/vite, so a page only downloads what it shows
const extra = {};
const loading = {};

// for icons simple-icons doesn't have, svg is the whole <svg> element as a string
export function AddBrandIcon(name, svg) {
    extra[name] = svg;
}

function Fetch(name) {
    if (extra[name] !== undefined) {
        return Promise.resolve(extra[name]);
    }
    if (loading[name] === undefined) {
        loading[name] = fetch(import.meta.env.BASE_URL + "brand-icons/" + name + ".svg").then((response) => {
            if (!response.ok) {
                return null;
            }
            return response.text();
        });
    }
    return loading[name];
}

function Apply() {
    for (const element of document.querySelectorAll("[brand]")) {
        const name = element.getAttribute("brand");
        element.removeAttribute("brand");

        // simple-icons slugs are only ever these
        if (!/^[a-z0-9]+$/.test(name)) {
            console.warn("Brand icon names are lowercase letters and numbers, got " + name);
            continue;
        }

        Fetch(name).then((svg) => {
            if (svg === null) {
                console.warn("No brand icon called " + name);
                return;
            }
            const template = document.createElement("template");
            template.innerHTML = svg;
            const icon = template.content.firstElementChild;
            icon.classList.add("brand-icon");
            element.replaceWith(icon);
        });
    }
}

export function InitBrandIcons() {
    Apply();
    new MutationObserver(Apply).observe(document.body, { childList: true, subtree: true });
}
