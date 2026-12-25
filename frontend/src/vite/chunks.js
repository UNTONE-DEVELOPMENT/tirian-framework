// rolldown gives every combination of pages its own chunk, down to files of a few hundred bytes
// what index.js always loads goes in two files instead: tirian for what tirian's own pages use too, and site for the rest
export function chunkGroups(index, pluginEntries) {
    let always = null;
    let shared = null;

    // everything these import, also through other files. not what they only load later
    function FindImports(context, entries) {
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
            shared = FindImports(context, pluginEntries);
        }
        return always.has(id);
    }

    return {
        plugin: {
            name: "tirian:chunks",
            // watch builds change what imports what
            buildStart() {
                always = null;
                shared = null;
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
