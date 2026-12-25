// build-time text substitution for css. lets you define two kinds of thing:
//
//   var --lumen-gradient(angle) {
//       linear-gradient(angle, var(--lumen-accent-1), var(--lumen-accent-2));
//   }
//
//   add --lumen-center(pagewidth) {
//       width: calc(pagewidth + 32px);
//       padding-left: 16px;
//       padding-right: 16px;
//   }
//
// and call them anywhere in the project:
//
//   background: var(--lumen-gradient(90deg));
//   add: --lumen-center(var(--page-width));
//
// "var" functions resolve to a single value and are substituted into the
// declaration they appear in. "add" functions are mixins: the call expands
// in place into the declarations of the body, keeping source order so the
// cascade behaves the way the file reads.
//
// none of this is valid css until the build runs. it needs three pieces:
//
//   1. ReadDefinitions — reads every css file in src before anything is built,
//      so it doesn't matter which file comes first
//   2. Parse — a postcss parser that takes the definitions out, postcss can't
//      read those. files that come in through @import are parsed with it too
//   3. ExpandFunctions — the postcss plugin that resolves every call site
//
// the store is global rather than per-file on purpose: functions are defined
// once (typically in a variables file) and called from everywhere.

import fs from "node:fs";
import path from "node:path";
import postcss from "postcss";
import { MAX_DEPTH, expandMixinCall, expandValue, extractDefinitions, normaliseMixinCalls } from "./css-functions-parse.js";

const MIXIN_PROP = "add";

// nearly every file has none of this, those go to postcss untouched
const MAYBE_SYNTAX = /(?:^|[\s;{}])(?:var|add)\s+--[\w-]+\s*\(/;

const store = new Map();       // name -> { kind: "var"|"add", params, body|decls }
const sourceFiles = new Set(); // every file path that has ever defined something

function Merge(functions, file) {
    for (const [name, fn] of functions) {
        store.set(name, fn);
    }
    if (functions.size > 0) {
        sourceFiles.add(file);
    }
}

function FindCss(folder) {
    const files = [];
    for (const entry of fs.readdirSync(folder, { withFileTypes: true })) {
        const full = path.join(folder, entry.name);
        if (entry.isDirectory()) {
            files.push(...FindCss(full));
        } else if (entry.name.endsWith(".css")) {
            files.push(full);
        }
    }
    return files.sort();
}

function ReadDefinitions(folder) {
    store.clear();
    sourceFiles.clear();
    for (const file of FindCss(folder)) {
        const css = fs.readFileSync(file, "utf8");
        if (MAYBE_SYNTAX.test(css)) {
            Merge(extractDefinitions(css).functions, file);
        }
    }
}

function Parse(css, options) {
    const text = css.toString();
    if (!MAYBE_SYNTAX.test(text)) {
        return postcss.parse(css, options);
    }

    const extracted = extractDefinitions(text);
    // everything in src is known already, this is for css from outside of it
    const file = path.resolve(options.from ?? "");
    if (!sourceFiles.has(file)) {
        Merge(extracted.functions, file);
    }
    return postcss.parse(normaliseMixinCalls(extracted.css), options);
}

// a mixin can use other mixins, one that ends up in itself stays in the output as it is
function ExpandMixins(value, warn, depth = 0) {
    const decls = [];
    for (const decl of expandMixinCall(value, store, warn)) {
        if (decl.prop.toLowerCase() === MIXIN_PROP && depth < MAX_DEPTH) {
            decls.push(...ExpandMixins(decl.value, warn, depth + 1));
            continue;
        }
        decls.push(decl);
    }
    return decls;
}

// in Once and not Declaration, vite rewrites url()s right after and has to see the ones from mixins
function ExpandFunctions() {
    return {
        postcssPlugin: "tirian-css-functions",
        Once(root, { result }) {
            let used = false;

            root.walkDecls((decl) => {
                const warn = (message) => result.warn(message, { node: decl });

                if (decl.prop.toLowerCase() === MIXIN_PROP) {
                    used = true;
                    const expanded = ExpandMixins(decl.value, warn);

                    // nothing resolved — leave the declaration in place so
                    // the problem is visible in the output rather than
                    // silently vanishing.
                    if (expanded.length === 0) {
                        return;
                    }

                    for (const { prop, value } of expanded) {
                        decl.cloneBefore({ prop, value });
                    }
                    decl.remove();
                    return;
                }

                if (!/var\(\s*--[\w-]+\s*\(/.test(decl.value)) {
                    return;
                }
                used = true;
                decl.value = expandValue(decl.value, store, warn);
            });

            if (!used) {
                return;
            }
            // so editing a definition rebuilds the files that used it
            for (const file of sourceFiles) {
                result.messages.push({ type: "dependency", plugin: "tirian-css-functions", file, parent: root.source?.input.file });
            }
        },
    };
}

// goes in vite's css.postcss, a site's own plugins come after it
export const cssFunctions = {
    parser: Parse,
    plugins: [ExpandFunctions()],
};

export function cssFunctionsPlugin(root) {
    return {
        name: "tirian:css-functions",
        // runs again for every rebuild in dev
        buildStart() {
            ReadDefinitions(path.join(root, "src"));
        }
    };
}
