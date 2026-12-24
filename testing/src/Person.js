// somebody using the site, everyone has their own browser window and cookies
export class Person {
    number = 1;
    // their id from TEST_USERS, null when there are fewer
    user = null;
    page = null;
    // how each task and flow went, by class
    done = new Map();

    #context = null;
    #pending = new Set();

    constructor(number, user) {
        this.number = number;
        this.user = user;
    }

    // onProblem gets everything the site did wrong, onRequest every request to it
    async Open(browser, url, onRequest, onProblem) {
        if (this.page !== null) {
            return;
        }
        this.#context = await browser.newContext({
            viewport: { width: 1280, height: 900 },
            locale: "en-US",
            ignoreHTTPSErrors: true,
        });
        this.page = await this.#context.newPage();

        const origin = new URL(url).origin;
        this.page.on("pageerror", (error) => {
            onProblem("js error: " + error.message.split("\n")[0]);
        });
        this.page.on("request", (request) => {
            if (["fetch", "xhr"].includes(request.resourceType())) {
                this.#pending.add(request);
            }
            if (new URL(request.url()).origin === origin) {
                onRequest(request.method(), new URL(request.url()).pathname);
            }
        });
        this.page.on("requestfinished", (request) => {
            this.#pending.delete(request);
        });
        this.page.on("requestfailed", (request) => {
            this.#pending.delete(request);
        });
        this.page.on("response", (response) => {
            const target = new URL(response.url());
            if (target.origin !== origin) {
                return;
            }
            const isFile = ["script", "stylesheet", "font", "image"].includes(response.request().resourceType());
            if (response.status() >= 500 || (response.status() >= 400 && isFile)) {
                onProblem(target.pathname + " answered " + response.status());
            }
        });
    }

    // waits for requests that are still going, up to timeout ms
    async Settle(timeout) {
        const end = Date.now() + timeout;
        // a click can take a moment to turn into a request
        await Bun.sleep(100);
        while (this.#pending.size > 0 && Date.now() < end) {
            await Bun.sleep(50);
        }
    }

    async Close() {
        if (this.#context !== null) {
            await this.#context.close();
        }
    }
}
