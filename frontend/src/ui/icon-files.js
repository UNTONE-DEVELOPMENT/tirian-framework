// swaps elements for svg files out of the build, each icon is only downloaded once a page shows it
// shared by brand icons and lucide icons, including elements added later
export function InitIconFiles({ attribute, folder, className, extra = {} }) {
    const loading = {};

    function Fetch(name) {
        if (extra[name] !== undefined) {
            return Promise.resolve(extra[name]);
        }
        if (loading[name] === undefined) {
            loading[name] = fetch(import.meta.env.BASE_URL + folder + "/" + name + ".svg").then((response) => {
                if (!response.ok) {
                    return null;
                }
                return response.text();
            });
        }
        return loading[name];
    }

    function Apply() {
        for (const element of document.querySelectorAll("[" + attribute + "]")) {
            const name = element.getAttribute(attribute);
            element.removeAttribute(attribute);

            if (!/^[a-z0-9-]+$/.test(name)) {
                console.warn("Icon names are lowercase letters, numbers and dashes, got " + name);
                continue;
            }

            Fetch(name).then((svg) => {
                if (svg === null) {
                    console.warn("No icon called " + name + " in " + folder);
                    return;
                }
                const template = document.createElement("template");
                template.innerHTML = svg;
                const icon = template.content.querySelector("svg");
                icon.classList.add(className, ...element.classList);
                element.replaceWith(icon);
            });
        }
    }

    Apply();
    new MutationObserver(Apply).observe(document.body, { childList: true, subtree: true });
}
