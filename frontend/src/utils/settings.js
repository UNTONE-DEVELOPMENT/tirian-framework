// settings saved in the browser, keys go into localStorage exactly as given
const callbacks = {};
let listening = false;

function Parse(stored) {
    try {
        return JSON.parse(stored);
    } catch (e) {
        // saved before everything was json, so it's just the string
        return stored;
    }
}

function RunCallbacks(key, value) {
    for (const callback of callbacks[key] ?? []) {
        callback(value);
    }
}

// the storage event only fires in the other tabs
function Listen() {
    if (listening) {
        return;
    }
    listening = true;

    window.addEventListener("storage", (event) => {
        // no newValue means it was removed, there's nothing to pass on
        if (event.storageArea !== window.localStorage || event.newValue === null) {
            return;
        }
        RunCallbacks(event.key, Parse(event.newValue));
    });
}

export function GetSetting(key, fallback) {
    let stored = null;
    try {
        stored = localStorage.getItem(key);
    } catch (e) {
        // storage is blocked
    }
    if (stored === null) {
        return fallback;
    }
    return Parse(stored);
}

export function SetSetting(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch (e) {
        // storage is blocked or full
    }
    RunCallbacks(key, value);
}

export function OnSetting(key, callback) {
    Listen();
    if (callbacks[key] === undefined) {
        callbacks[key] = [];
    }
    callbacks[key].push(callback);
}
