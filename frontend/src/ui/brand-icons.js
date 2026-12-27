import { OnPageChange } from "./observer.js";

const extra = {
    // simple-icons dropped linkedin after v11, this is the v11 one
    linkedin: '<svg role="img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><title>LinkedIn</title><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>',
};
const loading = {};

// for icons simple-icons doesn't have, svg is the whole <svg> element as a string
export function AddBrandIcon(name, svg) {
    extra[name] = svg;
}

// each icon is only downloaded once a page shows it
function Fetch(name) {
    if (extra[name] !== undefined) {
        return Promise.resolve(extra[name]);
    }
    if (loading[name] === undefined) {
        const url = import.meta.env.BASE_URL + import.meta.env.TIRIAN_BRAND_ICONS + "/" + name + ".svg";
        loading[name] = fetch(url).then((response) => {
            if (!response.ok) {
                console.warn("No brand icon called " + name);
                return null;
            }
            return response.text();
        }).catch((e) => {
            // no connection, or the page is being left. the next one tries again
            delete loading[name];
            console.warn("Couldn't load the brand icon " + name, e);
            return null;
        });
    }
    return loading[name];
}

function Apply() {
    for (const element of document.querySelectorAll("[brand], [simple-icon]")) {
        const name = element.getAttribute("brand") ?? element.getAttribute("simple-icon");
        element.removeAttribute("brand");
        element.removeAttribute("simple-icon");
        // keeps its size while the svg loads
        element.classList.add("brand-icon");

        if (!/^[a-z0-9-]+$/.test(name)) {
            console.warn("Icon names are lowercase letters, numbers and dashes, got " + name);
            continue;
        }

        Fetch(name).then((svg) => {
            if (svg === null) {
                return;
            }
            const template = document.createElement("template");
            template.innerHTML = svg;
            const icon = template.content.querySelector("svg");
            icon.classList.add(...element.classList);
            if (element.hasAttribute("style")) {
                icon.setAttribute("style", element.getAttribute("style"));
            }
            element.replaceWith(icon);
        });
    }
}

// <i brand="github"></i> is swapped for that simple-icons svg, simple-icon="github" works too
export function InitBrandIcons() {
    OnPageChange(Apply);
}
