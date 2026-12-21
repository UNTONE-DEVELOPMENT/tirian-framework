import fs from "node:fs";
import http from "node:http";
import path from "node:path";
import { createRequire } from "node:module";
import { pathToFileURL } from "node:url";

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

// harmony dev runs vite build --watch, this tells open pages to reload after a rebuild or a php change.
// the port comes from TIRIAN_RELOAD_PORT, without it the plugin does nothing
let reloadServer = null;
let reloadClients = [];

function SendReload() {
    for (const res of reloadClients) {
        res.write("data: reload\n\n");
    }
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
                SendReload();
            }
        });
    }
}

function reloadPlugin(watchDirs) {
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
        closeBundle() {
            SendReload();
        }
    };
}

export async function tirian(overrides = {}, modify = null) {
    const root = path.resolve(overrides.root ?? process.cwd());
    const siteRoot = path.resolve(root, "..");

    const vite = await importFromSite(root, "vite");
    if (vite === null) {
        throw new Error("tirian: could not find vite, run npm install in " + root);
    }

    const tirianJson = readJson(path.join(siteRoot, "tirian.json")) ?? {};

    const plugins = [];

    if (tirianJson.frontend && tirianJson.frontend.react === true) {
        const reactModule = await importFromSite(root, "@vitejs/plugin-react");
        if (reactModule === null) {
            throw new Error("tirian: tirian.json has frontend.react = true but @vitejs/plugin-react is not installed. run: npm install -D @vitejs/plugin-react react react-dom");
        }
        plugins.push(reactModule.default());
    }

    if (tirianJson.frontend && tirianJson.frontend.svelte === true) {
        const svelteModule = await importFromSite(root, "@sveltejs/vite-plugin-svelte");
        if (svelteModule === null) {
            throw new Error("tirian: tirian.json has frontend.svelte = true but @sveltejs/vite-plugin-svelte is not installed. run: npm install -D @sveltejs/vite-plugin-svelte svelte");
        }
        plugins.push(svelteModule.svelte());
    }

    plugins.push(reloadPlugin([
        path.join(siteRoot, "app"),
        path.join(siteRoot, "src"),
    ]));

    const input = {
        index: path.join(root, "src/index.js"),
        ...listViewEntries(root),
    };

    const defaults = {
        root,
        // dev and prod are the same build, php serves public/dist either way
        base: "/dist/",
        plugins,
        resolve: {
            // the package is a symlink, react, svelte and friends must resolve from the site
            preserveSymlinks: true,
        },
        build: {
            outDir: path.resolve(siteRoot, "public/dist"),
            emptyOutDir: true,
            manifest: true,
            cssCodeSplit: true,
            rollupOptions: {
                input,
                output: {
                    entryFileNames: "assets/[name]-[hash].js",
                    chunkFileNames: "assets/[name]-[hash].js",
                    assetFileNames: "assets/[name]-[hash][extname]",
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
