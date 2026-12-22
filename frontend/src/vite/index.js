import fs from "node:fs";
import http from "node:http";
import path from "node:path";
import { createRequire } from "node:module";
import { fileURLToPath, pathToFileURL } from "node:url";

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

// every simple-icons and lucide svg into the build, tirian/ui fetches the ones a page uses
function iconsPlugin() {
    let outDir = null;
    return {
        name: "tirian:icons",
        apply: "build",
        configResolved(config) {
            outDir = path.resolve(config.root, config.build.outDir);
        },
        writeBundle() {
            // the package doesn't export package.json, any icon finds the folder
            const require = createRequire(import.meta.url);
            const brand = path.dirname(require.resolve("simple-icons/icons/github.svg"));
            fs.cpSync(brand, path.join(outDir, "brand-icons"), { recursive: true });
            const lucide = path.dirname(require.resolve("lucide-static/icons/check.svg"));
            fs.cpSync(lucide, path.join(outDir, "lucide-icons"), { recursive: true });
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

    plugins.push(iconsPlugin());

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

    const defaults = {
        root,
        // dev and prod are the same build, php serves public/dist either way
        base: "/dist/",
        plugins,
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
                output: {
                    entryFileNames: "assets/[name]-[hash].js",
                    chunkFileNames: "assets/[name]-[hash].js",
                    assetFileNames,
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
