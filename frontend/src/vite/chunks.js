// rolldown gives every combination of pages its own chunk, down to files of a few hundred bytes
// what index.js always loads goes in two files instead: tirian for what tirian's own pages use too, and site for the rest
export function chunkGroups(index, pluginEntries) {
    let always = null;
    let shared = null;

    // everything these import, also through other files. what they only load later is in there with later on
    function FindImports(context, entries, later = false) {
        const found = new Set();
        const queue = [...entries];
        while (queue.length > 0) {
            const id = queue.pop();
            if (found.has(id)) {
                continue;
            }
            found.add(id);
            const info = context.getModuleInfo(id);
            if (info !== null) {
                queue.push(...info.importedIds);
                if (later) {
                    queue.push(...info.dynamicallyImportedIds);
                }
            }
        }
        for (const entry of entries) {
            found.delete(entry);
        }
        return found;
    }

    function IsAlways(id, context) {
        if (always === null) {
            always = FindImports(context, [index]);
            // a tirian page that loads something later would get the site's css with it otherwise
            shared = FindImports(context, pluginEntries, true);
        }
        return always.has(id);
    }

    function CheckChunk(context, bundle, entry) {
        const seen = new Set();
        const queue = [entry];
        while (queue.length > 0) {
            const chunk = queue.pop();
            if (chunk === undefined || seen.has(chunk)) {
                continue;
            }
            seen.add(chunk);
            if (chunk.name === "site") {
                context.error("The page " + entry.name + " would load the site's own js and css, something it imports ended up in the site chunk");
            }
            for (const file of [...chunk.imports, ...chunk.dynamicImports]) {
                queue.push(bundle[file]);
            }
        }
    }

    return {
        plugin: {
            name: "tirian:chunks",
            // watch builds change what imports what
            buildStart() {
                always = null;
                shared = null;
            },
            // tirian's own pages never load the site's js or css, it would restyle them
            generateBundle(options, bundle) {
                for (const chunk of Object.values(bundle)) {
                    if (chunk.type === "chunk" && pluginEntries.includes(chunk.facadeModuleId)) {
                        CheckChunk(this, bundle, chunk);
                    }
                }
            }
        },
        // a group takes everything its files import along, so tirian has to go first
        codeSplitting: {
            groups: [
                {
                    priority: 2,
                    name(id, context) {
                        if (IsAlways(id, context) && shared.has(id)) {
                            return "tirian";
                        }
                        return null;
                    }
                },
                {
                    priority: 1,
                    name(id, context) {
                        if (IsAlways(id, context)) {
                            return "site";
                        }
                        return null;
                    }
                }
            ]
        }
    };
}
