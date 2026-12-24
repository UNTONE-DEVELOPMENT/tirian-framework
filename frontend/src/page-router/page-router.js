import { D2 } from "../d2.js";
import { StartPageView, StartView, StopView } from "../page/view.js";
import { RunPageChange } from "../ui/observer.js";
import { Modal, ModalButton } from "../ui/overlay.js";
import { ImagesOnScreen } from "../utils/on-screen.js";
import { PageData } from "../utils/page-data.js";
import { RandomString } from "../utils/random-string.js";
import { setHistory, setSamePage } from "../utils/url-query.js";
import { MarkLinks, Persist, Unpersist } from "./persist.js";
import { KeepScroll, ReadScroll, ShowScroll, Stage, StageScroll, Unstage, WaitForScroll } from "./scroll.js";

// swaps what PageRouter::Content() drew without reloading, everything around it stays
// php sends just the page when asked with X-Tirian-Page, see src/Plugins/PageRouter

// after this the old page dims
const SLOW_AFTER = 3000;
// one dead image shouldn't hold the page back forever
const CONTENT_TIMEOUT = 10000;
// still here this long after a normal load means it was a download
const DOWNLOAD_AFTER = 5000;
// a redirect loop shouldn't spin forever
const MAX_REDIRECTS = 5;

// files and api calls, never pages
const SKIPPED_PATHS = ["/api/", "/dist/"];

const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

// scripts in html that's put on the page later never run, a page with one has to load normally
function HasScripts(page) {
    for (const script of page.querySelectorAll("script")) {
        if (script.type === "" || script.type === "module" || script.type.includes("javascript")) {
            return true;
        }
    }
    return false;
}

function Send(name, detail = null) {
    window.dispatchEvent(new CustomEvent("tirian:" + name, { detail }));
}

export class PageRouter {
    // default texts, replace any of these to change them
    static strings = {
        leave_title: "Are you sure?",
        leave_text: "You will lose all changes!",
        leave: "Leave",
        stay: "Stay",
    };

    static started = false;
    // from php, which layout this is and which build it came from
    static layout = null;
    static revision = null;

    // what's on screen right now
    static page = null;
    static view = null;
    static key = null;
    static url = null;

    static navigationId = 0;
    static pending = null;

    static bar = null;
    static slowTimeout = null;
    static scrollTimeout = null;
    static fade = null;

    // Tirian.Start() calls this
    static async Start() {
        const data = PageData("tirian-page-router");
        const page = document.querySelector("[page-scope]");

        // pages that can't be swapped away from just load normally
        if (data === undefined || data.swap === false || page === null || HasScripts(page)) {
            return;
        }

        this.layout = data.layout;
        this.revision = data.revision;
        this.page = page;
        this.url = location.href;
        this.key = history.state?.page ?? RandomString(16);

        // the browser would only restore the document's scroll, and before the page is ready
        const scroll = history.state?.scroll ?? null;
        history.scrollRestoration = "manual";
        history.replaceState({ ...history.state, page: this.key }, "");
        if (scroll !== null) {
            this.KeepScroll(scroll);
        }
        MarkLinks(document);

        setHistory(
            (url) => this.SoftPush(url, { url: url }),
            (url) => this.SoftReplace(url, { url: url })
        );
        setSamePage((e) => this.IsSamePage(e));

        this.view = await StartPageView();
        this.started = true;

        this.bar = D2.Div("page-bar");
        document.body.appendChild(this.bar);

        document.addEventListener("click", (e) => this.OnClick(e));
        window.addEventListener("popstate", (e) => this.OnPopState(e));
        // capture so anything that scrolls inside the page counts too
        document.addEventListener("scroll", () => this.OnScroll(), { capture: true, passive: true });
        window.addEventListener("pagehide", () => {
            if (this.pending === null) {
                this.SaveScroll();
            }
        });
    }

    // for url changes that stay on the same page (tabs, filters, steps)
    static SoftPush(url, state = {}) {
        if (this.key !== null) {
            state = { ...state, page: this.key };
        }
        history.pushState(state, "", url);
        this.url = location.href;
    }

    static SoftReplace(url, state = {}) {
        if (this.key !== null) {
            state = { ...state, page: this.key };
        }
        history.replaceState(state, "", url);
        this.url = location.href;
    }

    // loads the current page again and stays where it is, for after something on it changed
    static Reload() {
        if (!this.started) {
            location.reload();
            return;
        }
        return this.Navigate(location.href, {
            push: false,
            key: this.key,
            scroll: ReadScroll(this.page),
            fresh: true
        });
    }

    static OnClick(e) {
        if (e.defaultPrevented) return;
        if (e.button !== 0) return;
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

        const link = e.target.closest("a[href]");
        if (link === null) return;
        if (link.target !== "" && link.target !== "_self") return;
        if (link.hasAttribute("download")) return;
        if (link.hasAttribute("page-reload")) return;
        if (link.origin !== location.origin) return;

        for (const path of SKIPPED_PATHS) {
            if (link.pathname.startsWith(path)) return;
        }

        // only the hash changed, the browser scrolls there itself
        if (link.pathname === location.pathname && link.search === location.search && link.href.includes("#")) return;

        e.preventDefault();
        this.Navigate(link.href);
    }

    // true when a popstate stays on the page that's showing (tabs, filters, steps)
    // anything else is the router's, the page on screen shouldn't react to it
    static IsSamePage(e) {
        if (this.key === null) return true;

        const state = e.state ?? {};
        if (state.page === this.key) return true;
        if (state.page !== undefined) return false;

        const current = new URL(this.url);
        return location.pathname === current.pathname && location.search === current.search;
    }

    static async OnPopState(e) {
        const state = e.state ?? {};

        // still this page, otabs and views handle their own url changes
        if (this.IsSamePage(e)) {
            const before = new URL(this.url);
            this.url = location.href;
            // between two hashes the browser would normally scroll
            if (this.pending === null && before.search === location.search && before.hash !== location.hash) {
                ShowScroll(this.page, state.scroll ?? null, location.hash);
            }
            return;
        }

        if (!(await this.CanLeave())) {
            // put back the url of the page that's still showing
            history.pushState({ page: this.key }, "", this.url);
            return;
        }

        this.Navigate(location.href, {
            push: false,
            key: state.page ?? null,
            scroll: state.scroll ?? null
        });
    }

    static OnScroll() {
        // the url already belongs to the next page
        if (this.pending !== null) return;

        const key = this.key;
        clearTimeout(this.scrollTimeout);
        this.scrollTimeout = setTimeout(() => {
            // a scroll right before leaving can land after the next page is up
            if (this.key !== key || this.pending !== null) return;
            this.SaveScroll();
        }, 100);
    }

    static SaveScroll() {
        history.replaceState({ ...history.state, page: this.key, scroll: ReadScroll(this.page) }, "");
    }

    static KeepScroll(scroll) {
        const key = this.key;
        KeepScroll(this.page, scroll, () => this.key === key && this.pending === null);
    }

    // the same check a real page leave does, editors cancel beforeunload when there's unsaved work
    static async CanLeave() {
        // a plain Event doesn't work with onbeforeunload handlers that return a text
        const event = document.createEvent("BeforeUnloadEvent");
        event.initEvent("beforeunload", false, true);
        window.dispatchEvent(event);
        if (!event.defaultPrevented && event.returnValue === "") {
            return true;
        }

        return await new Promise((resolve) => {
            const modal = new Modal(this.strings.leave_title, this.strings.leave_text, [
                new ModalButton(this.strings.leave, () => {
                    // before close(), onremove would answer false first
                    resolve(true);
                    modal.close();
                }, { style: "danger" }),
                new ModalButton(this.strings.stay, () => {
                    modal.close();
                    resolve(false);
                }, { focused: true }),
            ]);
            // esc or a click next to it
            modal.overlay.onremove = () => resolve(false);
        });
    }

    static HardNavigate(url, push) {
        // CanLeave already asked, the browser doesn't have to do it again
        window.addEventListener("beforeunload", (e) => e.stopImmediatePropagation(), { capture: true, once: true });

        const id = this.navigationId;
        setTimeout(() => {
            if (id !== this.navigationId) return;
            this.pending = null;
            this.HideLoading();
        }, DOWNLOAD_AFTER);

        if (url === location.href) {
            location.reload();
        } else if (push) {
            location.href = url;
        } else {
            location.replace(url);
        }
    }

    static async Navigate(url, options = {}) {
        let target = new URL(url, location.href);
        let push = options.push ?? true;

        if (!this.started || target.origin !== location.origin) {
            location.href = target.href;
            return;
        }

        // a followed redirect already asked
        if (push && !options.redirected && !(await this.CanLeave())) {
            return;
        }

        // clicking a link to the page you're on reloads it in place
        if (target.href === location.href) {
            push = false;
        }

        // back has to land where we are now, scroll events alone can miss the last bit
        if (push && !options.redirected && this.pending === null) {
            this.SaveScroll();
        }

        const id = ++this.navigationId;
        const replacePending = this.pending !== null && this.pending.pushed;
        this.CancelPending();

        const pending = {
            controller: new AbortController(),
            page: null,
            view: null,
            pushed: false,
            persisted: []
        };
        this.pending = pending;
        const signal = pending.controller.signal;

        Send("page-leave");
        this.ShowLoading();

        const request = { headers: { "X-Tirian-Page": this.layout }, signal };
        if (options.fresh) {
            request.cache = "no-cache";
        }

        let response;
        try {
            const resp = await fetch(target.href, request);
            if (resp.redirected) {
                const hash = target.hash;
                target = new URL(resp.url);
                target.hash = hash;
            }

            const type = resp.headers.get("Content-Type") ?? "";
            if (!type.includes("application/json")) {
                // a file or an error page, let the browser have it
                pending.controller.abort();
                if (id !== this.navigationId) return;
                this.HardNavigate(target.href, push);
                return;
            }
            response = await resp.json();
        } catch (e) {
            if (signal.aborted) return;
            this.HardNavigate(target.href, push);
            return;
        }
        if (id !== this.navigationId) return;

        if (response.route === "redirect") {
            const redirect = new URL(response.url, target.href);
            const redirects = options.redirects ?? 0;
            // off site (login), or going in circles
            if (redirect.origin !== location.origin || redirects >= MAX_REDIRECTS) {
                this.HardNavigate(redirect.href, push);
                return;
            }
            this.Navigate(redirect.href, {
                ...options,
                push: push,
                redirected: true,
                redirects: redirects + 1
            });
            return;
        }
        // another layout, or new js got deployed. the page has to come from the server
        if (response.route !== "page" || response.revision !== this.revision) {
            this.HardNavigate(target.href, push);
            return;
        }

        const template = document.createElement("template");
        template.innerHTML = response.html;
        const page = template.content.firstElementChild;
        if (HasScripts(page)) {
            this.HardNavigate(target.href, push);
            return;
        }

        let module = null;
        try {
            [module] = await Promise.all([
                this.ImportScript(response.script),
                this.LoadCss(response.css)
            ]);
        } catch (e) {
            this.HardNavigate(target.href, push);
            return;
        }
        if (id !== this.navigationId) return;

        // the old page stays on screen until the new one is ready, only its view stops
        StopView(this.view);
        this.view = null;

        const above = Stage(page, this.page);
        // before the old one, so getElementById and PageData find the new page first
        this.page.before(page);
        pending.page = page;

        // views read the url in init, so it changes now
        const key = options.key ?? RandomString(16);
        if (push && !replacePending) {
            history.pushState({ page: key }, "", target.href);
        } else {
            history.replaceState({ ...history.state, page: key }, "", target.href);
        }
        pending.pushed = push;
        this.key = key;
        this.url = location.href;

        // things both pages have (a sidebar) carry over as they are, before the view gets to them
        pending.persisted = Persist(this.page, page);
        MarkLinks(page);

        // tabs, dropdowns and the rest, same order as a normal load
        RunPageChange();
        const view = await StartView(module);
        if (id !== this.navigationId) {
            StopView(view);
            return;
        }
        pending.view = view;

        const scroll = options.scroll ?? null;
        await this.WaitForIslands(page, signal);
        if (id !== this.navigationId) return;

        StageScroll(page, scroll, target.hash, above);
        // going back, let galleries load in behind the old page so it doesn't show the top and jump down
        // a reload can have less on it than before, waiting wouldn't bring that back
        if (scroll !== null && !options.fresh) {
            await WaitForScroll(page, scroll, above, signal);
            if (id !== this.navigationId) return;
        }

        Send("page-ready", { page });
        await this.WaitForImages(page, signal);
        if (id !== this.navigationId) return;

        this.Fade(() => {
            // another click can still get in before the browser runs this
            if (id !== this.navigationId) return;
            this.Reveal(response, scroll, target.hash);
        });
    }

    static Reveal(response, scroll, hash) {
        const pending = this.pending;
        Unstage(pending.page);
        this.page.remove();

        document.title = response.title;
        this.page = pending.page;
        this.view = pending.view;
        this.pending = null;

        ShowScroll(this.page, scroll, hash);
        if (scroll !== null) {
            this.KeepScroll(scroll);
        }
        this.HideLoading();

        MarkLinks(document);
        Send("page-change", { page: this.page });
    }

    // the browser fades between a picture of the old page and the new one, so whatever they share stays put
    static Fade(swap) {
        if (document.startViewTransition === undefined || reducedMotion.matches) {
            swap();
            return;
        }

        const fade = document.startViewTransition(swap);
        this.fade = fade;
        document.documentElement.classList.add("page-fading");

        // skipped in a hidden tab or when another one starts, the page is swapped either way
        fade.ready.catch(() => {});
        fade.finished.catch(() => {}).then(() => {
            if (this.fade === fade) {
                document.documentElement.classList.remove("page-fading");
            }
        });
    }

    static CancelPending() {
        const pending = this.pending;
        if (pending === null) return;

        pending.controller.abort();
        StopView(pending.view);
        Unpersist(pending.persisted);
        if (pending.page !== null) {
            pending.page.remove();
        }
        this.pending = null;
    }

    static ImportScript(src) {
        if (src === null) {
            return null;
        }
        return import(/* @vite-ignore */ src);
    }

    // stylesheets stay once they're in, the ones in Css/Views only count on their own page
    static async LoadCss(files) {
        const loaded = [];
        for (const link of document.querySelectorAll("link[rel=stylesheet]")) {
            // harmony dev adds a query to these
            loaded.push(new URL(link.href).pathname);
        }

        const waiting = [];
        for (const file of files) {
            if (loaded.includes(file)) continue;

            const link = D2.CustomPlus("link", "", { "rel": "stylesheet", "href": file });
            waiting.push(new Promise((resolve, reject) => {
                link.addEventListener("load", resolve);
                link.addEventListener("error", () => {
                    link.remove();
                    reject(new Error("Could not load " + file));
                });
            }));
            document.head.appendChild(link);
        }
        await Promise.all(waiting);
    }

    // resolves early when the navigation is cancelled or it takes too long
    static async WaitFor(promises, signal) {
        if (promises.length === 0) return;

        const timeout = new Promise((resolve) => setTimeout(resolve, CONTENT_TIMEOUT));
        const aborted = new Promise((resolve) => signal.addEventListener("abort", resolve, { once: true }));
        await Promise.race([Promise.allSettled(promises), timeout, aborted]);
    }

    static async WaitForIslands(page, signal) {
        const waiting = [];
        for (const island of page.querySelectorAll("[island]")) {
            waiting.push(island.islandReady);
        }
        await this.WaitFor(waiting, signal);

        // let react draw what it got from its props
        await new Promise((resolve) => setTimeout(resolve, 0));
    }

    static async WaitForImages(page, signal) {
        const waiting = [];
        for (const img of ImagesOnScreen(page)) {
            if (img.complete) continue;
            if (img.loading === "lazy") continue;
            // lazy ones without a src, nothing is loading them
            if (!img.getAttribute("src")) continue;

            waiting.push(new Promise((resolve) => {
                img.addEventListener("load", resolve, { once: true });
                img.addEventListener("error", resolve, { once: true });
            }));
        }
        await this.WaitFor(waiting, signal);
    }

    static ShowLoading() {
        this.bar.classList.add("page-bar-active");

        clearTimeout(this.slowTimeout);
        this.slowTimeout = setTimeout(() => {
            this.page.classList.add("page-slow");
        }, SLOW_AFTER);
    }

    static HideLoading() {
        this.bar.classList.remove("page-bar-active");

        clearTimeout(this.slowTimeout);
        this.page.classList.remove("page-slow");
    }
}
