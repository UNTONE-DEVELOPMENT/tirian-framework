import path from "node:path";
import { fileURLToPath } from "node:url";
import { translateSourcesPlugin } from "./translate-sources.js";

function SourceFile(file) {
    return fileURLToPath(new URL("../" + file, import.meta.url));
}

// the frontend half of the Translations plugin: compiles lingui's macros in the files that import them
// without it StartTirian gets an empty module and nothing else happens
export async function translationsPlugins(root, importFromSite) {
    const enabled = process.env.TIRIAN_TRANSLATIONS === "1";
    const start = "virtual:tirian/translations";
    const wrapper = "virtual:tirian/translations-wrapper";

    const modules = {
        name: "tirian:translations",
        config() {
            if (enabled) {
                // the framework's imports of these have to find the site's
                return { resolve: { dedupe: ["@lingui/core", "@lingui/message-utils", "@lingui/react"] } };
            }
        },
        resolveId(source) {
            if (source === start || source === wrapper) {
                return "\0" + source;
            }
        },
        load(source) {
            if (source === "\0" + start) {
                if (!enabled) {
                    return "export {};";
                }
                return `import ${JSON.stringify(SourceFile("translations/time.js"))};`;
            }
            if (source === "\0" + wrapper) {
                const file = process.env.TIRIAN_TRANSLATIONS_WRAPPER;
                if (file === undefined) {
                    return "export const wrap = null;";
                }
                return `export { wrap } from ${JSON.stringify(SourceFile(file))};`;
            }
        }
    };
    if (!enabled) {
        return [modules];
    }

    const linguiModule = await importFromSite(root, "@lingui/vite-plugin");
    if (linguiModule === null) {
        throw new Error("tirian: the Translations plugin is on but lingui is not installed. run: bun add @lingui/core @lingui/message-utils && bun add -d @lingui/vite-plugin @lingui/cli (in frontend)");
    }
    return [modules, translateSourcesPlugin(path.resolve(root, "..")), linguiModule.lingui({
        // english isn't in any catalog, without this production builds drop it from the js
        macroTransform: { macro: { descriptorFields: "message" } },
        configPath: SourceFile("translations/lingui.config.js"),
    })];
}
