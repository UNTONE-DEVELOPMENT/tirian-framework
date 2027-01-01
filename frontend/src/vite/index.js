import { createHash } from "node:crypto";
import fs from "node:fs";
import http from "node:http";
import path from "node:path";
import { createRequire } from "node:module";
import { fileURLToPath, pathToFileURL } from "node:url";
import { chunkGroups } from "./chunks.js";
import { cssFunctions, cssFunctionsPlugin } from "./css-functions.js";
import { BuildIconFont, IconFontCss, SvgToGlyph } from "./icon-font.js";
import { pageRouterPlugin } from "./page-router.js";
import { serviceWorkerPlugin } from "./service-worker.js";
import { translationsPlugins } from "./translations.js";

// the package is usually a symlink out of node_modules, so plain imports of
// vite would resolve from the framework folder. fall back to the site's own copy
async function importFromSite(root, name) {
    try {
        return await import(name);
    } catch (e) {
        if (e.code !== "ERR_MODULE_NOT_FOUND" && e.code !== "MODULE_NOT_FOUND") {
            throw e;
        }
    }

    const siteRequire = createRequire(path.join(root, "package.json"));
    let resolved;
    try {
        resolved = siteRequire.resolve(name);
    } catch (e) {
        return null;
    }
    return await import(pathToFileURL(resolved).href);
}

function readJson(file) {
    if (!fs.existsSync(file)) {
        return null;
    }
    return JSON.parse(fs.readFileSync(file, "utf8"));
}

function listViewEntries(root) {
    const viewsDir = path.join(root, "src/JS/Views");
    const entries = {};
    if (!fs.existsSync(viewsDir)) {
        return entries;
    }

    for (const file of fs.readdirSync(viewsDir).sort()) {
        if (!file.endsWith(".js")) {
            continue;
        }
        let name = path.basename(file, ".js");
        // the main entry is called index, so a view called Index gets another name
        if (name.toLowerCase() === "index") {
            name = name + "-view";
        }
        entries[name] = path.join(viewsDir, file);
    }
    return entries;
}

// pages that come with a plugin, like the admin. Vite::AddEntry on the php side fills this in
function pluginEntries() {
    const entries = {};
    const listed = JSON.parse(process.env.TIRIAN_ENTRIES ?? "{}");
    for (const name in listed) {
        entries[name] = fileURLToPath(new URL("../" + listed[name], import.meta.url));
    }
    return entries;
}

// harmony dev runs vite build --watch, this tells open pages to reload after a rebuild or a php change.
// the port comes from TIRIAN_RELOAD_PORT, without it the plugin does nothing
let reloadServer = null;
let reloadClients = [];

// "css" swaps the stylesheets in place, "reload" reloads the page
function SendReload(message) {
    for (const res of reloadClients) {
        res.write("data: " + message + "\n\n");
    }
}

// css modules change class names in the js too, those need a full reload
function OnlyCss(files) {
    if (files.length === 0) {
        return false;
    }
    for (const file of files) {
        const clean = file.split("?")[0];
        if (clean.includes(".module.")) {
            return false;
        }
        if (!/\.(css|scss|sass|less|styl|stylus|pcss|postcss)$/.test(clean)) {
            return false;
        }
    }
    return true;
}

// css keeps its name in dev so the reload script can refetch it without a page reload
function DevAssetFileNames(asset) {
    for (const name of asset.names) {
        if (name.endsWith(".css")) {
            return "assets/[name][extname]";
        }
    }
    return "assets/[name]-[hash][extname]";
}

function StartReloadServer(port, watchDirs) {
    reloadServer = http.createServer((req, res) => {
        res.writeHead(200, {
            "Content-Type": "text/event-stream",
            "Cache-Control": "no-cache",
            "Connection": "keep-alive",
            "Access-Control-Allow-Origin": "*",
        });
        res.write(": connected\n\n");
        reloadClients.push(res);
        req.on("close", () => {
            reloadClients = reloadClients.filter((client) => client !== res);
        });
    });
    reloadServer.listen(port, "127.0.0.1");

    for (const dir of watchDirs) {
        if (!fs.existsSync(dir)) {
            continue;
        }
        fs.watch(dir, { recursive: true }, (event, file) => {
            if (file !== null && file.endsWith(".php")) {
                SendReload("reload");
            }
        });
    }
}

function reloadPlugin(watchDirs) {
    let changed = [];
    return {
        name: "tirian:reload",
        apply: "build",
        buildStart() {
            const port = parseInt(process.env.TIRIAN_RELOAD_PORT ?? "", 10);
            if (isNaN(port)) {
                return;
            }
            if (reloadServer === null) {
                StartReloadServer(port, watchDirs);
            }
        },
        watchChange(id) {
            changed.push(id);
        },
        closeBundle() {
            if (OnlyCss(changed)) {
                SendReload("css");
            } else {
                SendReload("reload");
            }
            changed = [];
        }
    };
}

// every simple-icons svg into the build, tirian/ui fetches the ones a page uses.
// browsers keep them for a year, so the version is in the folder's name
function brandIconsPlugin() {
    // the package doesn't export package.json, any icon finds the folder
    const require = createRequire(import.meta.url);
    const icons = path.dirname(require.resolve("simple-icons/icons/github.svg"));
    const version = readJson(path.join(icons, "../package.json")).version;
    const folder = "brand-icons-" + version;
    let outDir = null;
    return {
        name: "tirian:brand-icons",
        config() {
            return { define: { "import.meta.env.TIRIAN_BRAND_ICONS": JSON.stringify(folder) } };
        },
        configResolved(config) {
            outDir = path.resolve(config.root, config.build.outDir);
        },
        writeBundle() {
            // dev keeps the old build around, no need to copy all 3,400 again
            if (fs.existsSync(path.join(outDir, folder))) {
                return;
            }
            // renamed at the end, so a build that's stopped halfway doesn't leave half of them
            const copying = path.join(outDir, folder + "-copying");
            fs.cpSync(icons, copying, { recursive: true });
            fs.renameSync(copying, path.join(outDir, folder));
        }
    };
}

function findSvgs(dir) {
    const files = [];
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            files.push(...findSvgs(full));
        } else if (entry.name.endsWith(".svg")) {
            files.push(full);
        }
    }
    return files.sort();
}

// Social/FoxPlus.svg is social-fox-plus
function iconName(file) {
    return file
        .replace(/\.svg$/, "")
        .replace(/([a-z0-9])([A-Z])/g, "$1-$2")
        .replace(/[^a-zA-Z0-9]+/g, "-")
        .toLowerCase();
}

// a folder in src/Icons is a font, its name is what every class starts with
async function buildSiteFont(folder, prefix, out) {
    const icons = {};
    for (const file of findSvgs(folder)) {
        try {
            icons[iconName(path.relative(folder, file))] = await SvgToGlyph(fs.readFileSync(file, "utf8"));
        } catch (e) {
            throw new Error("tirian: couldn't turn " + file + " into an icon: " + e.message);
        }
    }
    if (Object.keys(icons).length === 0) {
        return null;
    }

    const { woff2, codes } = await BuildIconFont(prefix + "-icons", icons);
    // the hash is so a changed icon changes the css too
    const hash = createHash("sha256").update(woff2).digest("hex").slice(0, 8);
    const font = prefix + "-" + hash + ".woff2";
    const css = IconFontCss(prefix + "-icons", font, codes, (name) => [`.${prefix}-${name}`], [`[class*="${prefix}-"]`]);
    fs.writeFileSync(path.join(out, font), woff2);
    fs.writeFileSync(path.join(out, prefix + ".css"), css);
    return path.join(out, prefix + ".css");
}

// a site's own icons, start.js imports this. empty when there's no src/Icons
function siteIconsPlugin(root) {
    const id = "virtual:tirian/site-icons";
    const folder = path.join(root, "src/Icons");
    const out = path.join(root, "node_modules/.tirian-icons");
    return {
        name: "tirian:site-icons",
        resolveId(source) {
            if (source === id) {
                return "\0" + id;
            }
        },
        async load(source) {
            if (source !== "\0" + id) {
                return;
            }
            if (!fs.existsSync(folder)) {
                return "export {};";
            }

            fs.rmSync(out, { recursive: true, force: true });
            fs.mkdirSync(out, { recursive: true });

            const imports = [];
            this.addWatchFile(folder);
            for (const entry of fs.readdirSync(folder, { withFileTypes: true })) {
                if (!entry.isDirectory()) {
                    continue;
                }
                const from = path.join(folder, entry.name);
                for (const file of findSvgs(from)) {
                    this.addWatchFile(file);
                }
                const css = await buildSiteFont(from, iconName(entry.name), out);
                if (css !== null) {
                    imports.push(`import ${JSON.stringify(css)};`);
                }
            }
            return imports.join("\n") + "\nexport {};";
        }
    };
}

// what Tirian.Start() mounts. only the frameworks turned on in tirian.json are in it, so the others never get built
function islandsPlugin(frontend) {
    const id = "virtual:tirian/islands";
    return {
        name: "tirian:islands",
        resolveId(source) {
            if (source === id) {
                return "\0" + id;
            }
        },
        load(source) {
            if (source !== "\0" + id) {
                return;
            }

            const imports = [];
            const mounts = [];
            if (frontend.react === true) {
                const file = fileURLToPath(new URL("../react/island.js", import.meta.url));
                imports.push(`import { MountIslands as MountReact } from ${JSON.stringify(file)};`);
                mounts.push(`    MountReact(import.meta.glob("/src/JS/Islands/**/*.{jsx,tsx}"), options.react);`);
            }
            if (frontend.svelte === true) {
                const file = fileURLToPath(new URL("../svelte/island.js", import.meta.url));
                imports.push(`import { MountIslands as MountSvelte } from ${JSON.stringify(file)};`);
                mounts.push(`    MountSvelte(import.meta.glob("/src/JS/Islands/**/*.svelte"), options.svelte);`);
            }

            return [
                ...imports,
                "export function MountSiteIslands(options) {",
                ...mounts,
                "}",
            ].join("\n");
        }
    };
}

// maps would show everyone the original code, so they never stay in public
function sourceMapsPlugin(siteRoot) {
    let assets = null;
    return {
        name: "tirian:source-maps",
        apply: "build",
        configResolved(config) {
            assets = path.resolve(config.root, config.build.outDir, "assets");
        },
        writeBundle() {
            const folder = path.join(siteRoot, "storage/sourcemaps");
            fs.mkdirSync(folder, { recursive: true });
            for (const file of fs.readdirSync(assets)) {
                if (file.endsWith(".map")) {
                    fs.copyFileSync(path.join(assets, file), path.join(folder, file));
                    fs.unlinkSync(path.join(assets, file));
                }
            }
        }
    };
}

export async function tirian(overrides = {}, modify = null) {
    const root = path.resolve(overrides.root ?? process.cwd());
    const siteRoot = path.resolve(root, "..");

    const vite = await importFromSite(root, "vite");
    if (vite === null) {
        throw new Error("tirian: could not find vite, run harmony install");
    }

    const tirianJson = readJson(path.join(siteRoot, "tirian.json")) ?? {};

    const plugins = [];

    if (tirianJson.frontend && tirianJson.frontend.react === true) {
        const reactModule = await importFromSite(root, "@vitejs/plugin-react");
        if (reactModule === null) {
            throw new Error("tirian: tirian.json has frontend.react = true but @vitejs/plugin-react is not installed. run: bun add -d @vitejs/plugin-react && bun add react react-dom (in frontend)");
        }
        plugins.push(reactModule.default());
    }

    if (tirianJson.frontend && tirianJson.frontend.svelte === true) {
        const svelteModule = await importFromSite(root, "@sveltejs/vite-plugin-svelte");
        if (svelteModule === null) {
            throw new Error("tirian: tirian.json has frontend.svelte = true but @sveltejs/vite-plugin-svelte is not installed. run: bun add -d @sveltejs/vite-plugin-svelte && bun add svelte (in frontend)");
        }
        plugins.push(svelteModule.svelte());
    }

    plugins.push(cssFunctionsPlugin(root));
    plugins.push(serviceWorkerPlugin(root, vite));
    plugins.push(brandIconsPlugin());
    plugins.push(siteIconsPlugin(root));

    plugins.push(islandsPlugin(tirianJson.frontend ?? {}));
    plugins.push(pageRouterPlugin(root));
    plugins.push(...await translationsPlugins(root, importFromSite));

    // hidden means the js doesn't mention its map
    let sourcemap = false;
    if (process.env.TIRIAN_SOURCE_MAPS === "1") {
        sourcemap = "hidden";
        plugins.push(sourceMapsPlugin(siteRoot));
    }

    plugins.push(reloadPlugin([
        path.join(siteRoot, "app"),
        path.join(siteRoot, "site"),
    ]));

    const input = {
        index: path.join(root, "src/index.js"),
        ...listViewEntries(root),
        ...pluginEntries(),
    };

    // vite empties outDir on every watch rebuild, php has no manifest until it finishes.
    // harmony dev keeps the old build around instead, harmony build still starts clean
    let emptyOutDir = true;
    let assetFileNames = "assets/[name]-[hash][extname]";
    if (process.env.TIRIAN_RELOAD_PORT !== undefined) {
        emptyOutDir = false;
        assetFileNames = DevAssetFileNames;
    }
    // building on the server, while people are using the old one
    if (process.env.TIRIAN_KEEP_OLD === "1") {
        emptyOutDir = false;
    }

    const chunks = chunkGroups(input.index, Object.values(pluginEntries()));
    plugins.push(chunks.plugin);

    const defaults = {
        root,
        // dev and prod are the same build, php serves public/dist either way
        base: "/dist/",
        plugins,
        css: {
            postcss: cssFunctions,
        },
        resolve: {
            // the tirian package is a workspace symlink into vendor, so imports from inside it
            // would find their own copies of these, there must only ever be the site's
            dedupe: ["react", "react-dom", "svelte"],
        },
        build: {
            outDir: path.resolve(siteRoot, "public/dist"),
            emptyOutDir,
            manifest: true,
            sourcemap,
            cssCodeSplit: true,
            rollupOptions: {
                input,
                // vite throws the exports of entries away, a page script's View is one
                preserveEntrySignatures: "exports-only",
                output: {
                    entryFileNames: "assets/[name]-[hash].js",
                    chunkFileNames: "assets/[name]-[hash].js",
                    assetFileNames,
                    codeSplitting: chunks.codeSplitting,
                },
            },
        },
    };

    const rest = { ...overrides };
    delete rest.root;
    let config = vite.mergeConfig(defaults, rest);

    if (typeof modify === "function") {
        const modified = await modify(config);
        if (modified !== undefined) {
            config = modified;
        }
    }

    return config;
}
