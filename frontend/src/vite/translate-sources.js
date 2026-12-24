// writes .vite/translate-sources.json, which of the site's source files end up in which entries
// /tirian/translate (WeblateConnector) uses it with the pot references to work out which pages a string can be on
import path from "node:path";

export function translateSourcesPlugin(siteRoot) {
    function relative(id) {
        const file = id.split("?")[0];
        // virtual modules, packages and the framework aren't in the pot
        if (file.startsWith("\0") || file.includes("node_modules")) {
            return null;
        }
        const short = path.relative(siteRoot, file).split(path.sep).join("/");
        if (short.startsWith("..") || short.startsWith("vendor/") || !/\.[jt]sx?$/.test(short)) {
            return null;
        }
        return short;
    }

    // the entry's own chunk and everything it imports, now or later
    function chunksOf(bundle, name, seen) {
        const chunk = bundle[name];
        if (chunk === undefined || chunk.type !== "chunk" || seen.has(chunk)) {
            return seen;
        }
        seen.add(chunk);
        for (const next of [...chunk.imports, ...chunk.dynamicImports]) {
            chunksOf(bundle, next, seen);
        }
        return seen;
    }

    return {
        name: "tirian:translate-sources",
        apply: "build",
        generateBundle(options, bundle) {
            const files = {};
            for (const [name, entry] of Object.entries(bundle)) {
                if (entry.type !== "chunk" || !entry.isEntry || !entry.facadeModuleId) {
                    continue;
                }
                const entryName = relative(entry.facadeModuleId);
                if (entryName === null) {
                    continue;
                }

                for (const chunk of chunksOf(bundle, name, new Set())) {
                    for (const id of chunk.moduleIds) {
                        const file = relative(id);
                        if (file === null) {
                            continue;
                        }
                        files[file] ??= [];
                        if (!files[file].includes(entryName)) {
                            files[file].push(entryName);
                        }
                    }
                }
            }
            this.emitFile({ type: "asset", fileName: ".vite/translate-sources.json", source: JSON.stringify(files) });
        }
    };
}
