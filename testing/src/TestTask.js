import { existsSync } from "node:fs";
import { Test } from "./Test.js";

// what somebody would click on, in the order they're looked for
const CLICKABLE = ["button", "link", "tab", "menuitem", "option", "checkbox", "radio", "switch"];

// one thing a person can do, site/Tests/Tasks
// targets are the text on the page, or a selector when they start with [
export class TestTask extends Test {
    // ms to wait for something to show up
    timeout = 10000;

    // what it's busy with, for the error when it gets stuck
    step = null;

    // playwright's page, for anything that isn't in here
    get page() {
        return this.person.page;
    }

    async Go(path) {
        await this.#Step("Go " + path, async () => {
            await this.person.Settle(this.timeout);
            let url = path;
            if (path.startsWith("/")) {
                url = this.run.url + path;
            }
            const response = await this.page.goto(url, { timeout: this.timeout * 3 });
            if (response !== null && response.status() >= 400) {
                throw new Error("the page answered " + response.status());
            }
        });
    }

    async Reload() {
        await this.#Step("Reload", async () => {
            // reloading too soon would cancel whatever is still being saved
            await this.person.Settle(this.timeout);
            await this.page.reload({ timeout: this.timeout * 3 });
        });
    }

    async Click(target) {
        await this.#Step("Click " + target, async () => {
            const element = await this.#Find(target, this.#Clickable(target));
            await element.click({ timeout: this.timeout });
        });
    }

    // replaces what was in the field
    async Type(target, text) {
        await this.#Step("Type in " + target, async () => {
            const element = await this.#Find(target, this.#Fields(target));
            await element.fill(text, { timeout: this.timeout });
        });
    }

    // picks an option of a <select> by its text or value
    async Select(target, option) {
        await this.#Step("Select " + option + " in " + target, async () => {
            const element = await this.#Find(target, this.#Fields(target));
            await element.selectOption(option, { timeout: this.timeout });
        });
    }

    // file is a name in site/Tests/Files. target is a file input, or whatever opens the file picker
    async Upload(target, file) {
        await this.#Step("Upload " + file + " to " + target, async () => {
            const path = this.File(file);

            // file inputs are usually hidden, so this one doesn't have to be visible
            if (target.startsWith("[")) {
                const element = this.page.locator(target).first();
                await element.waitFor({ state: "attached", timeout: this.timeout });
                const isInput = await element.evaluate((node) => node.matches("input[type=file]"));
                if (isInput) {
                    await element.setInputFiles(path, { timeout: this.timeout });
                    return;
                }
            }

            const element = await this.#Find(target, this.#Clickable(target));
            const [chooser] = await Promise.all([
                this.page.waitForEvent("filechooser", { timeout: this.timeout }),
                element.click({ timeout: this.timeout }),
            ]);
            await chooser.setFiles(path);
        });
    }

    async Sees(target) {
        await this.#Step("Sees " + target, async () => {
            await this.#Until("it never showed up", async () => {
                return await this.#IsSeen(target);
            });
        });
    }

    async DoesntSee(target) {
        await this.#Step("DoesntSee " + target, async () => {
            // not there yet isn't the same as not there
            await this.person.Settle(this.timeout);
            await this.#Until("it's still there", async () => {
                return await this.#IsSeen(target) === false;
            });
        });
    }

    // what's in a field, true or false for a checkbox
    async HasValue(target, value) {
        await this.#Step("HasValue " + target, async () => {
            const element = await this.#Find(target, this.#Fields(target));
            let found = null;
            await this.#Until(() => "it's " + JSON.stringify(found) + " and not " + JSON.stringify(value), async () => {
                found = await element.evaluate((node) => {
                    if (node.type === "checkbox" || node.type === "radio") {
                        return node.checked;
                    }
                    return node.value ?? node.textContent;
                }, null, { timeout: this.timeout });
                return found === value;
            });
        });
    }

    // the picture itself has to be there, not just the <img>
    async ImageLoaded(target) {
        await this.#Step("ImageLoaded " + target, async () => {
            const element = this.page.locator(target).first();
            await element.waitFor({ state: "attached", timeout: this.timeout });
            // lazy ones only load once they're on screen
            await element.scrollIntoViewIfNeeded({ timeout: this.timeout });
            await this.#Until("the image never loaded", async () => {
                return await element.evaluate((node) => node.complete && node.naturalWidth > 0, null, { timeout: this.timeout });
            });
        });
    }

    // full path of something in site/Tests/Files
    File(name) {
        const path = this.run.folder + "/Files/" + name;
        if (!existsSync(path)) {
            throw new Error("site/Tests/Files/" + name + " doesn't exist");
        }
        return path;
    }

    async #Step(name, callback) {
        this.step = name;
        await callback();
        this.step = null;
    }

    async #Until(problem, check) {
        const end = Date.now() + this.timeout;
        while (true) {
            if (await check()) {
                return;
            }
            if (Date.now() > end) {
                if (typeof problem === "function") {
                    problem = problem();
                }
                throw new Error(problem);
            }
            await Bun.sleep(100);
        }
    }

    #Clickable(target) {
        if (target.startsWith("[")) {
            return [this.page.locator(target)];
        }
        const locators = [];
        for (const role of CLICKABLE) {
            locators.push(this.page.getByRole(role, { name: target, exact: true }));
        }
        locators.push(this.page.getByLabel(target, { exact: true }));
        locators.push(this.page.getByText(target, { exact: true }));
        return locators;
    }

    #Fields(target) {
        if (target.startsWith("[")) {
            return [this.page.locator(target)];
        }
        return [
            this.page.getByLabel(target, { exact: true }),
            this.page.getByPlaceholder(target, { exact: true }),
        ];
    }

    // playwright counts opacity 0 as visible, nobody can see that
    async #IsSeen(target) {
        let locator = this.page.getByText(target);
        if (target.startsWith("[")) {
            locator = this.page.locator(target);
        }
        return await locator.filter({ visible: true }).evaluateAll((nodes) => {
            return nodes.some((node) => node.checkVisibility({ opacityProperty: true, visibilityProperty: true }));
        });
    }

    // waits for exactly one, clicking the wrong Delete button would be worse than failing
    async #Find(target, locators) {
        let element = null;
        let count = 0;
        const problem = () => {
            if (count > 1) {
                return "there are " + count + " of them, use a [selector] that only fits one";
            }
            return "it never showed up";
        };

        await this.#Until(problem, async () => {
            count = 0;
            for (const locator of locators) {
                const visible = locator.filter({ visible: true });
                count = await visible.count();
                if (count === 1) {
                    element = visible;
                    return true;
                }
                if (count > 1) {
                    return false;
                }
            }
            return false;
        });
        return element;
    }
}
