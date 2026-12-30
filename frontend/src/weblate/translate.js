// /tirian/translate, weblate and the site side by side
// the site runs in translate mode inside its iframe (see overlay.js), weblate gets weblate-bridge.js injected by nginx

// looks like the rest of tirian, nothing from the site's own css
import "../css/index.css";
import "../icons/lucide.css";
import {D2} from "../d2.js";
import {StartBase} from "../start-base.js";
import {Languages} from "../translations/index.js";
import {PageData} from "../utils/page-data.js";
import {GetSetting, SetSetting} from "../utils/settings.js";
import {Hello} from "./link.js";

import "./translate.css";

const config = PageData("tirian-translate");
const site = PageData("tirian-weblate");
const weblateOrigin = new URL(config.weblate).origin;

// lingui id => {c: weblate checksum, p: indexes into paths (best first), l: file:line it's from}
const units = config.data.units;
const paths = config.data.paths;

// checksum => lingui id
const idsByChecksum = {};
for (const id in units) {
    idsByChecksum[units[id].c] = id;
}

let language = null;
let currentPath = "/";
let currentPathname = "/";
let pickMode = false;
// the weblate string they're on, kept so reloads and language switches stay on it
let lastChecksum = null;
let desktopLayout = true;
let warnedOld = false;

// the string we're looking for on the site side: {request, id, queue, tried, waiting}
let search = null;
let searchCounter = 0;

let page, weblateFrame, siteFrame, siteOuter, pathInput, statusText, pickButton, layoutButton, languageDropdown;

function languages() {
    return Languages().filter((item) => item.Code !== "en" && item.Code !== "debug");
}

function readCookie(name) {
    for (const part of document.cookie.split(";")) {
        const [key, value] = part.trim().split("=");
        if (key === name) return decodeURIComponent(value);
    }
    return null;
}

function pickLanguage() {
    const codes = languages().map((item) => item.Code);

    const cookie = readCookie("translate");
    if (cookie && codes.includes(cookie)) return cookie;

    // browser language, then the first one
    for (const tag of navigator.languages) {
        const base = tag.split("-")[0];
        for (const code of codes) {
            if (code === tag.replace("-", "_") || code === base) return code;
        }
    }
    return codes[0];
}

function setStatus(text, link = null) {
    statusText.innerHTML = "";
    statusText.appendChild(document.createTextNode(text));

    if (link) {
        const linkElement = D2.Link(link.text, "", link.url);
        linkElement.target = "_blank";
        linkElement.rel = "noopener";
        statusText.appendChild(linkElement);
    }
}

function weblateUrl(checksum = null) {
    let url = config.weblate + config.weblatePath + language + "/";
    if (checksum) {
        url += "?checksum=" + checksum;
    }
    return url;
}

// where they were last, so a reload doesn't throw them off
function savedPath() {
    const path = GetSetting("translate.path", "/");
    if (typeof path !== "string") return "/";
    if (!path.startsWith("/")) return "/";
    if (path.startsWith("/translate") || path.startsWith("/tirian/translate")) return "/";
    return path;
}

function savedWeblateUrl() {
    if (lastChecksum) {
        return weblateUrl(lastChecksum);
    }

    // not on a string, a list or the overview
    const url = GetSetting("translate.weblateUrl", null);
    if (typeof url === "string" && url.startsWith(config.weblate + config.weblatePath + language + "/")) {
        return url;
    }
    return weblateUrl();
}

function rememberWeblate(checksum, url) {
    lastChecksum = checksum;
    SetSetting("translate.checksum", checksum);
    SetSetting("translate.weblateUrl", url);
}

function setPath(path) {
    currentPath = path;
    currentPathname = path.split("?")[0];
    pathInput.value = path;
    SetSetting("translate.path", path);
}

// read by php, only counts for pages inside the site iframe
function setLanguageCookie(code) {
    document.cookie = "translate=" + encodeURIComponent(code) + "; path=/; max-age=31536000; SameSite=Lax";
}

function setLanguage(code, reloadWeblate = true) {
    language = code;
    setLanguageCookie(code);

    if (reloadWeblate) {
        weblateFrame.src = weblateUrl(lastChecksum);
    }
    // the cookie only changes what the site renders on the next load
    siteFrame.src = currentPath;
}

function sendToSite(message) {
    message.source = "tirian-translate-page";
    siteFrame.contentWindow.postMessage(message, window.location.origin);
}

function navigateSite(path) {
    if (!path.startsWith("/")) {
        path = "/" + path;
    }
    // "//another.site" isn't a path
    if (new URL(path, window.location.origin).origin !== window.location.origin) return;
    // no /translate inside /translate
    if (path.startsWith("/translate") || path.startsWith("/tirian/translate")) return;
    siteFrame.src = path;
}

function setPickMode(enabled) {
    pickMode = enabled;
    pickButton.classList.toggle("active", pickMode);
    sendToSite({type: "pick", enabled: pickMode});
}

// site -> weblate
function selectOnWeblate(id) {
    const unit = units[id];
    if (unit == null) {
        setStatus("This string isn't on Weblate yet, the sync runs every hour");
        return;
    }
    weblateFrame.src = weblateUrl(unit.c);
    setStatus("Opened on Weblate");
}

// weblate -> site: the current page first, then every page it could be on, best guess first
function showOnSite(id, waitForPage = false) {
    searchCounter++;

    const queue = [];
    for (const index of units[id].p) {
        queue.push(paths[index]);
    }

    search = {request: searchCounter, id, queue, tried: new Set(), waiting: false, total: queue.length};

    if (waitForPage) {
        search.waiting = true;
        setStatus("Looking for the string...");
        return;
    }
    locateHere();
}

function locateHere() {
    search.tried.add(currentPathname);
    search.waiting = false;
    sendToSite({type: "locate", request: search.request, id: search.id});
}

function nextPage() {
    while (search.queue.length > 0) {
        const path = search.queue.shift();
        if (search.tried.has(path)) continue;

        search.tried.add(path);
        search.waiting = true;
        setStatus("Looking on " + path + "...");
        navigateSite(path);
        return true;
    }
    return false;
}

function giveUp() {
    const location = units[search.id].l;
    search = null;

    if (location == null) {
        setStatus("Couldn't find it on any page");
        return;
    }

    const file = location.replace(/:\d+$/, "");
    const line = location.slice(file.length + 1);
    // without a place to read the code, just say where
    if (!config.source) {
        setStatus("Couldn't find it on any page, it's only shown in some situations. It comes from " + location);
        return;
    }
    setStatus("Couldn't find it on any page, it's only shown in some situations. It comes from ", {
        text: location,
        url: config.source + file + "#L" + line,
    });
}

// what the outlined thing is, when it's not just text on the page
function foundText(message) {
    if (message.kinds.includes("tooltip")) {
        return "Found it, it's the tooltip on the outlined element";
    }
    if (message.attributes.includes("placeholder")) {
        return "Found it, it's the placeholder in the outlined box";
    }
    if (message.attributes.includes("title")) {
        return "Found it, it's the hover text of the outlined element";
    }
    if (message.attributes.includes("aria-label")) {
        return "Found it, it's read out by screen readers for the outlined element";
    }
    if (message.attributes.includes("alt")) {
        return "Found it, it's the description of the outlined image";
    }
    if (message.count > 1) {
        return "Found it in " + message.count + " places";
    }
    return "Found it";
}

function onLocated(message) {
    if (search == null) return;
    if (message.request !== search.request) return;

    if (message.result === "found" || message.result === "revealed") {
        search = null;
        setStatus(foundText(message));
        return;
    }

    if (message.result === "title") {
        search = null;
        setStatus("It's the page title, the text on the browser tab");
        return;
    }

    if (message.result === "inside") {
        search = null;
        setStatus("It's inside the outlined part, it only shows once that's opened or used");
        return;
    }

    // absent, or hidden with nothing to point at
    if (!nextPage()) {
        giveUp();
    }
}

function onSiteMessage(message) {
    if (message.type === "page") {
        setPath(message.path);
        // new document, it starts with pick mode off
        sendToSite({type: "pick", enabled: pickMode});

        if (search && search.waiting) {
            locateHere();
        }
    }

    if (message.type === "select") {
        // picking something cancels looking for something
        search = null;
        selectOnWeblate(message.id);
    }

    if (message.type === "located") {
        onLocated(message);
    }
}

function onWeblateMessage(message) {
    // switching language reloads the site, so a lookup has to wait for the new page
    let reloading = false;

    // the old bridge sends no version at all
    if (!(message.version >= site.bridgeVersion) && !warnedOld) {
        warnedOld = true;
        setStatus("Weblate is still loading an older bridge script, reload once it's been updated");
    }

    if (message.lang && message.lang !== language) {
        const known = languages().some((item) => item.Code === message.lang);
        if (known) {
            reloading = true;
            setLanguage(message.lang, false);
            languageDropdown.value = message.lang;
        }
    }

    if (message.type === "current") {
        rememberWeblate(message.checksum, message.url);
    }

    if (message.type === "unit") {
        const id = idsByChecksum[message.checksum];
        if (id == null) {
            setStatus(site.name + " doesn't know this string yet, the sync runs every hour");
            return;
        }
        showOnSite(id, reloading);
    }
}

function onMessage(event) {
    const message = event.data;
    if (message == null || typeof message !== "object") return;

    if (event.origin === window.location.origin && event.source === siteFrame.contentWindow) {
        if (message.source !== "tirian-translate") return;
        onSiteMessage(message);
        return;
    }

    if (event.origin === weblateOrigin && event.source === weblateFrame.contentWindow) {
        if (message.source !== "weblate-bridge") return;
        onWeblateMessage(message);
    }
}

// null once it's left the site, reading another site's location throws
function siteLocation() {
    try {
        const location = siteFrame.contentWindow.location;
        return location.pathname + location.search;
    } catch (e) {
        return null;
    }
}

// the page message only comes from the site's pages, this catches everything else too
function onSiteLoad() {
    const path = siteLocation();

    if (path == null) {
        search = null;
        pathInput.value = "";
        pathInput.placeholder = "Not on " + site.name;
        setStatus("This page isn't part of " + site.name + ", use the home button to get back");
        return;
    }

    pathInput.placeholder = "/";
    setPath(path);

    // pages that never report in (blank, errors) would leave the search stuck
    if (search && search.waiting) {
        const request = search.request;
        setTimeout(() => {
            skipIfStuck(request);
        }, 1500);
    }
}

function skipIfStuck(request) {
    if (search == null) return;
    if (search.request !== request) return;
    if (!search.waiting) return;

    if (!nextPage()) {
        giveUp();
    }
}

function languageName(code) {
    const item = languages().find((item) => item.Code === code);
    if (item == null) return code;
    return item.EnglishName + " (" + item.Name + ")";
}

// desktop keeps the site at a desktop width and scales it down to fit
const DESKTOP_WIDTH = 1280;
const MOBILE_WIDTH = 400;

function fitSite() {
    const width = siteOuter.clientWidth;
    const height = siteOuter.clientHeight;

    if (!desktopLayout) {
        siteFrame.style.width = Math.min(MOBILE_WIDTH, width) + "px";
        siteFrame.style.height = height + "px";
        siteFrame.style.transform = "";
        return;
    }

    if (width >= DESKTOP_WIDTH) {
        siteFrame.style.width = width + "px";
        siteFrame.style.height = height + "px";
        siteFrame.style.transform = "";
        return;
    }

    const scale = width / DESKTOP_WIDTH;
    siteFrame.style.width = DESKTOP_WIDTH + "px";
    siteFrame.style.height = (height / scale) + "px";
    siteFrame.style.transform = "scale(" + scale + ")";
}

function setLayout(desktop) {
    desktopLayout = desktop;
    // not "mobile", sites use that class to hide things on desktop
    siteOuter.classList.toggle("translate-mobile", !desktopLayout);
    if (desktopLayout) {
        layoutButton.querySelector("p").innerText = "Desktop";
    } else {
        layoutButton.querySelector("p").innerText = "Mobile";
    }
    fitSite();
}

// dragging the divider, iframes would eat the pointer events so they get turned off while dragging
function startDrag(event) {
    event.preventDefault();
    page.classList.add("dragging");

    const move = (moveEvent) => {
        const rect = page.querySelector(".translate-frames").getBoundingClientRect();
        let fraction = (moveEvent.clientX - rect.left) / rect.width;
        fraction = Math.max(0.2, Math.min(0.8, fraction));
        page.style.setProperty("--translate-split", (fraction * 100) + "%");
    };
    const stop = () => {
        page.classList.remove("dragging");
        window.removeEventListener("pointermove", move);
        window.removeEventListener("pointerup", stop);
    };

    window.addEventListener("pointermove", move);
    window.addEventListener("pointerup", stop);
}

function build() {
    page = document.getElementById("translate-page");
    language = pickLanguage();
    // the cookie has to be there before the site loads
    setLanguageCookie(language);
    lastChecksum = GetSetting("translate.checksum", null);
    currentPath = savedPath();
    currentPathname = currentPath.split("?")[0];

    const options = languages().map((item) => ({name: languageName(item.Code), value: item.Code}));

    const bar = D2.Div("translate-bar", () => {
        D2.Div("translate-bar-title", () => {
            D2.Text("h1", site.name + " Translate");
        });

        languageDropdown = D2.Dropdown(options, language, true, (value) => {
            setLanguage(value);
        });

        pickButton = D2.IconButton("mouse-pointer-click", "Pick strings");
        pickButton.setAttribute("tooltip", "Click a string on the site to open it on Weblate. You can also hold Alt");
        pickButton.addEventListener("click", () => {
            setPickMode(!pickMode);
        });

        const home = D2.IconButton("home", "");
        home.setAttribute("tooltip", "Home");
        home.addEventListener("click", () => {
            navigateSite("/");
        });

        D2.Div("translate-path", () => {
            pathInput = D2.Input("/", "text", currentPath);
            pathInput.addEventListener("keydown", (event) => {
                if (event.key === "Enter") {
                    navigateSite(pathInput.value.trim());
                }
            });
        });

        layoutButton = D2.IconButton("monitor-smartphone", "Desktop");
        layoutButton.addEventListener("click", () => {
            setLayout(!desktopLayout);
        });

        statusText = D2.Text("p", "", "translate-status");
    });

    const frames = D2.Div("translate-frames", () => {
        weblateFrame = D2.CustomPlus("iframe", "translate-weblate", {src: savedWeblateUrl(), title: "Weblate"});
        weblateFrame.addEventListener("load", () => Hello(weblateFrame));

        const divider = D2.Div("translate-divider");
        divider.addEventListener("pointerdown", startDrag);

        siteOuter = D2.Div("translate-site", () => {
            siteFrame = D2.CustomPlus("iframe", "", {src: currentPath, title: site.name});
        });
        siteFrame.addEventListener("load", onSiteLoad);
    });

    page.appendChild(bar);
    page.appendChild(frames);

    new ResizeObserver(fitSite).observe(siteOuter);
    window.addEventListener("message", onMessage);

    setStatus("Press \"" + site.texts.show + "\" on Weblate, or pick a string here");
}

StartBase();

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", build);
} else {
    build();
}
