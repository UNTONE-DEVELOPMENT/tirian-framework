// query params and {sections} of the current url, without reloading
// sites with their own router (anthera) can swap how history is written with setHistory
let push = (url) => {
    window.history.pushState({ url: url }, null, url);
};
let replace = (url) => {
    window.history.replaceState({ url: url }, null, url);
};

export function setHistory(pushFn, replaceFn) {
    push = pushFn;
    replace = replaceFn;
}

// back/forward fires popstate for other pages too when a site has its own router
// that one can say if it's still the same page with setSamePage
let samePage = () => true;

export function setSamePage(check) {
    samePage = check;
}

export function isSamePage(e) {
    return samePage(e);
}

function Write(url, pushHistory) {
    if (pushHistory) {
        push(url);
    } else {
        replace(url);
    }
}

export function insertParam(key, value, pushHistory = false) {
    if (!key) {
        return;
    }

    const url = new URL(window.location.href);
    if (value === undefined || value === null) {
        url.searchParams.delete(key);
    } else {
        url.searchParams.set(key, value);
    }
    Write(url.toString(), pushHistory);
}

export function getParam(key, fallback) {
    const value = new URLSearchParams(window.location.search).get(key);
    if (value === null) {
        return fallback;
    }
    return value;
}

export function removeParam(key, pushHistory = true) {
    if (!key) {
        return;
    }

    const url = new URL(window.location.href);
    if (!url.searchParams.has(key)) {
        return;
    }
    url.searchParams.delete(key);
    Write(url.toString(), pushHistory);
}

// getSections("/portfolio/{key}") on /portfolio/abc is { key: "abc" }, null when the path doesn't match
export function getSections(pattern) {
    const sections = window.location.pathname.split("/");
    const parts = pattern.split("/");

    const found = {};
    for (let x = 0; x < parts.length; x++) {
        if (parts[x].startsWith("{")) {
            found[parts[x].slice(1, -1)] = sections[x];
        } else if (parts[x] !== sections[x]) {
            return null;
        }
    }
    return found;
}

// query string and hash are kept
export function setSections(pattern, values, pushHistory = true) {
    const sections = window.location.pathname.split("/");
    const parts = pattern.split("/");

    for (let x = 0; x < parts.length; x++) {
        if (parts[x].startsWith("{")) {
            sections[x] = encodeURIComponent(values[parts[x].slice(1, -1)]);
        }
    }
    Write(sections.join("/") + window.location.search + window.location.hash, pushHistory);
}

export function removeSection(pattern, key, pushHistory = true) {
    const sections = window.location.pathname.split("/");
    const parts = pattern.split("/");

    const kept = [];
    for (let x = 0; x < parts.length; x++) {
        if (parts[x] === "{" + key + "}") {
            continue;
        }
        kept.push(sections[x]);
    }
    Write(kept.join("/") + window.location.search + window.location.hash, pushHistory);
}
