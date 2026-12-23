import { fileURLToPath } from "node:url";

// what the macros are compiled with
export default {
    sourceLocale: "en",
    locales: ["en"],
    runtimeConfigModule: [fileURLToPath(new URL("./i18n.js", import.meta.url)), "i18n"],
};
