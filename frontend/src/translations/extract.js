// writes messages.pot from every string in the site's php and js, harmony translations:extract runs it in frontend/
import path from "node:path";
import { createRequire } from "node:module";
import { pathToFileURL } from "node:url";
import { CreatePhpExtractor } from "./php-extractor.js";

const [siteRoot, folder] = process.argv.slice(2);

// lingui is the site's, and some of its packages only come with its cli
async function importFrom(file, name) {
    return await import(pathToFileURL(createRequire(file).resolve(name)).href);
}

const site = path.join(process.cwd(), "package.json");
let cli;
try {
    cli = createRequire(site).resolve("@lingui/cli/api");
} catch (e) {
    console.error("@lingui/cli is not installed, run: bun add -d @lingui/cli (in frontend)");
    process.exit(1);
}
const { getCatalogs } = await importFrom(site, "@lingui/cli/api");
const { createBabelExtractor } = await importFrom(site, "@lingui/cli/api/extractors/babel");
const { makeConfig } = await importFrom(cli, "@lingui/conf");
const { formatter } = await importFrom(cli, "@lingui/format-po");
const { generateMessageId } = await importFrom(cli, "@lingui/message-utils/generateMessageId");

// /*i18n*/ strings come in under their own text, everything else under a generated id
// the same text both ways would be in the file twice, which weblate rejects
function Dedupe(catalog) {
    const groups = new Map();
    for (const [id, message] of Object.entries(catalog)) {
        const key = (message.context ?? "") + "\u0000" + (message.message ?? id);
        if (!groups.has(key)) {
            groups.set(key, []);
        }
        groups.get(key).push([id, message]);
    }

    const deduped = {};
    for (const entries of groups.values()) {
        // only the one with a generated id has the text in it
        const [id, message] = entries.find((entry) => entry[1].message !== undefined) ?? entries[0];
        const origins = new Map();
        for (const entry of entries) {
            for (const origin of entry[1].origin ?? []) {
                origins.set(origin.join(":"), origin);
            }
        }
        deduped[id] = { ...message, origin: [...origins.values()] };
    }
    return deduped;
}

const po = formatter();
const config = makeConfig({
    rootDir: siteRoot,
    sourceLocale: "en",
    locales: ["en"],
    format: {
        ...po,
        serialize(catalog, context) {
            return po.serialize(Dedupe(catalog), context);
        }
    },
    extractors: [createBabelExtractor(), CreatePhpExtractor(generateMessageId)],
    catalogs: [{
        // the {locale} is for lingui, the pot goes next to where those would be
        path: path.join(folder, "{locale}"),
        include: [
            "<rootDir>/app",
            "<rootDir>/site",
            "<rootDir>/frontend/src",
            // "around 2 hours ago"
            "<rootDir>/vendor/tirian/framework/frontend/src/translations/time.js",
        ],
        exclude: ["<rootDir>/**/node_modules/**"],
    }],
});

let failed = false;
for (const catalog of await getCatalogs(config)) {
    const messages = await catalog.makeTemplate({ orderBy: config.orderBy });
    if (messages === false) {
        failed = true;
        continue;
    }
    console.log(Object.keys(messages).length + " messages in " + catalog.templateFile);
}
if (failed) {
    console.error("Some files couldn't be read, messages.pot is still the old one");
    process.exit(1);
}
