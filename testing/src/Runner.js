import { readFileSync } from "node:fs";
import { chromium } from "playwright-core";

// ./harmony test starts this: bun Runner.js
// everything about the site comes from php in TIRIAN_TEST

const BROWSERS = ["chromium", "google-chrome-stable", "google-chrome", "chromium-browser", "brave"];

const options = JSON.parse(process.env.TIRIAN_TEST);
const folder = options.root + "/site/Tests";

// the same copy the tests import, a linked framework can have two paths
const { TestRun } = await import(Bun.resolveSync("tirian-testing", folder));

const module = await import(options.file);
const Class = module[options.name] ?? module.default;
if (typeof Class !== "function") {
    console.log(options.file + " has to export a class called " + options.name);
    process.exit(1);
}

let executable = options.browser;
if (executable === "") {
    executable = BROWSERS.map((browser) => Bun.which(browser)).find((path) => path !== null);
}
if (executable === undefined) {
    console.log("No chromium found, install it or set TEST_BROWSER to its path");
    process.exit(1);
}

const launch = { executablePath: executable, headless: !options.show };
// too fast to follow otherwise
if (options.show) {
    launch.slowMo = 300;
}
const browser = await chromium.launch(launch);

const run = new TestRun({ ...options, browser: browser, folder: folder });
let ok = false;
try {
    await run.Do(Class, 1);
    ok = run.Summary();

    if (options.untested) {
        const untested = run.Untested(JSON.parse(readFileSync(options.routes, "utf8")));
        if (untested.length > 0) {
            console.log("\nNever tested:");
            for (const route of untested) {
                console.log("  " + route.method.padEnd(6) + route.path);
            }
        }
    }
} finally {
    await run.Close();
    await browser.close();
}
if (!ok) {
    process.exit(1);
}
process.exit(0);
