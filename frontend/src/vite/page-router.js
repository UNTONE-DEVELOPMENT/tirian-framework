import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

// at-rules that can't go inside @scope
const TOP_LEVEL = [
    "charset",
    "import",
    "namespace",
    "keyframes",
    "-webkit-keyframes",
    "font-face",
    "property",
    "counter-style",
    "font-feature-values",
    "font-palette-values",
    "view-transition",
];

function CleanId(id) {
    return id.split("?")[0].split(path.sep).join("/");
}

// Css/Views/Admin/Panel.css is Admin/Panel, null for css that's somewhere else
function ScopeName(root, id) {
    const relative = path.relative(path.join(root, "src/Css/Views"), CleanId(id)).split(path.sep).join("/");
    if (relative.startsWith("..") || path.isAbsolute(relative)) {
        return null;
    }
    if (!/\.(css|scss|sass|less|styl|stylus|pcss|postcss)$/.test(relative)) {
        return null;
    }
    return relative.replace(/\.[a-z]+$/, "");
}

// everything in the file only counts inside a page that uses it, so two pages can be there at once
//   - the page's own element is :scope
//   - @global { ... } reaches the whole document, but only while the page is the one on screen
//   - @keyframes, @font-face and the like stay outside, they can't be scoped
export async function ScopeCss(css, name) {
    const postcss = (await import("postcss")).default;
    const root = postcss.parse(css);
    const page = `[page-scope~="${name}"]`;

    function Wrap(container) {
        let scope = null;
        for (const node of [...container.nodes]) {
            if (node.type === "atrule" && node.name === "global") {
                scope = null;
                node.name = "scope";
                node.params = `(:root:has(${page}:not(.page-staging)))`;
                continue;
            }
            if (node.type === "atrule" && TOP_LEVEL.includes(node.name.toLowerCase())) {
                scope = null;
                continue;
            }
            // layers stay on the outside, the names after @layer can't be scoped
            if (node.type === "atrule" && node.name === "layer") {
                scope = null;
                if (node.nodes !== undefined) {
                    Wrap(node);
                }
                continue;
            }

            // a new one after anything that stayed outside, so the order doesn't change
            if (scope === null) {
                scope = postcss.atRule({ name: "scope", params: `(${page})`, nodes: [] });
                node.before(scope);
            }
            scope.append(node);
        }
    }

    Wrap(root);
    return root.toString();
}

// nothing in it but css imports, so there's nothing to run again
function OnlyStyles(file) {
    const code = fs.readFileSync(file, "utf8")
        .replace(/\/\*[\s\S]*?\*\//g, "")
        .replace(/^\s*\/\/.*$/gm, "")
        .replace(/^\s*import\s+["'][^"']+\.(css|scss|sass|less|styl|stylus|pcss|postcss)["'];?\s*$/gm, "");
    return code.trim() === "";
}

// the view css a script brings along, also through other files. not what it only loads later
function FindScopes(context, root, id, scopes = new Set(), seen = new Set()) {
    if (seen.has(id)) {
        return scopes;
    }
    seen.add(id);

    const name = ScopeName(root, id);
    if (name !== null) {
        scopes.add(name);
        return scopes;
    }
    const info = context.getModuleInfo(id);
    if (info !== null) {
        for (const imported of info.importedIds) {
            FindScopes(context, root, imported, scopes, seen);
        }
    }
    return scopes;
}

// the frontend half of the PageRouter plugin. without it StartTirian gets a function that does nothing
export function pageRouterPlugin(root) {
    const id = "virtual:tirian/page-router";
    const enabled = process.env.TIRIAN_PAGE_ROUTER === "1";
    return {
        name: "tirian:page-router",
        resolveId(source) {
            if (source === id) {
                return "\0" + id;
            }
        },
        load(source) {
            if (source !== "\0" + id) {
                return;
            }
            if (!enabled) {
                return "export function StartPageRouter() {}";
            }
            const file = fileURLToPath(new URL("../page-router/start.js", import.meta.url));
            return `export { StartPageRouter } from ${JSON.stringify(file)};`;
        },
        // after vite's own css step, so @import and sass are already done
        async transform(code, source) {
            if (!enabled) {
                return;
            }
            const name = ScopeName(root, source);
            if (name === null) {
                return;
            }
            return { code: await ScopeCss(code, name), map: null };
        },
        // Assets::PageFiles reads this
        generateBundle(options, bundle) {
            if (!enabled) {
                return;
            }

            const pages = {};
            for (const chunk of Object.values(bundle)) {
                if (chunk.type !== "chunk" || !chunk.isEntry || !chunk.facadeModuleId) {
                    continue;
                }
                const file = path.relative(root, CleanId(chunk.facadeModuleId)).split(path.sep).join("/");
                if (!file.startsWith("src/JS/Views/")) {
                    continue;
                }

                let kind = "plain";
                if (chunk.exports.includes("default")) {
                    kind = "view";
                } else if (OnlyStyles(CleanId(chunk.facadeModuleId))) {
                    kind = "styles";
                }
                pages[file] = { kind, scopes: [...FindScopes(this, root, chunk.facadeModuleId)] };
            }
            this.emitFile({
                type: "asset",
                fileName: ".vite/pages.json",
                source: JSON.stringify(pages, null, 2),
            });
        }
    };
}
