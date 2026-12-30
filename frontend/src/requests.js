import { D2 } from "./d2.js";
import { ReadObjects } from "./objects/index.js";
import { Overlay } from "./ui/overlay.js";
import { LoaderOverlay } from "./ui/loader-overlay.js";
import { deleteFromDB, getFromDB, openDB, putInDB } from "./utils/indexeddb.js";
import { PushToast } from "./ui/toasts.js";
import { Timings } from "./utils/timings.js";

const DEFAULT_RETRY_COUNT = 0;
const DEFAULT_CACHE_TTL = 5; // seconds
const MAX_HOOK_RETRIES = 2;
const LEAVING_MS = 5000;

// next to files, everything else goes in this field as json. Routing.php has the same name
const JSON_FIELD = "__json";

// ─── in-flight deduplication ──────────────────────────────────────────────────

const inFlight = new Map();

// ─── hooks ────────────────────────────────────────────────────────────────────

const globalHooks = {
    request: [],
    received: [],
    response: [],
    cacheKey: [],
};

const alertHandlers = new Map();

export class Requests {
    // default texts, replace any of these to change them
    static strings = {
        // one for each alert, used when the response has no message of its own
        system_error: "Unknown backend error, please contact support",
        restricted: "Your account is not currently allowed to do this action.",
        logged_out: "You need to be logged in to do this.",
        page_expired: "This page has expired, reload it and try again.",
        rate_limited: "Slow down! You are being rate limited.",
        maintenance: "The site is down for maintenance, try again in a bit.",
        message: "Something went wrong",

        // {label} is what the status means, {url} is the path that was asked for
        http_error: "{label} at {url}",
        network_error: "Couldn't reach the server, check your connection",
        file_too_big: "That file is too big",
        more_info: "More Info",
        log_in: "Log in",
        reload: "Reload",
        close: "close",
    };

    // "request": fn(req), may change req.url, req.body, req.headers
    // "received": fn(resp), only for looking. runs for every answer, also ones a response hook sends again
    // "response": async fn(resp, ctx), return ctx.Retry(extraData) to send the request again
    // "cacheKey": fn(key, info), return the new key
    static Hook(name, fn) {
        if (typeof globalHooks[name] === "undefined") {
            throw new Error("Unknown request hook: " + name);
        }
        globalHooks[name].push(fn);
        return () => {
            const index = globalHooks[name].indexOf(fn);
            if (index > -1) {
                globalHooks[name].splice(index, 1);
            }
        };
    }

    // runs when a response comes back with this alert, replaces what's built in for it
    static OnAlert(alert, fn) {
        if (alertHandlers.has(alert) === false) {
            alertHandlers.set(alert, []);
        }
        alertHandlers.get(alert).push(fn);
        return () => {
            const list = alertHandlers.get(alert);
            const index = list.indexOf(fn);
            if (index > -1) {
                list.splice(index, 1);
            }
        };
    }
}

// per request hooks (options.hooks) run before the global ones
function hooksFor(name, options) {
    const list = [];
    const perRequest = options?.hooks?.[name];
    if (typeof perRequest === "function") {
        list.push(perRequest);
    } else if (Array.isArray(perRequest)) {
        list.push(...perRequest);
    }
    list.push(...globalHooks[name]);
    return list;
}

// ─── error types ──────────────────────────────────────────────────────────────

export class RequestError extends Error {
    constructor(message, { status, body, shown } = {}) {
        super(message);
        this.name = "RequestError";
        this.status = status ?? null;
        this.body = body ?? null;
        // the visitor has already been told, no need for another toast
        this.shown = shown ?? false;
    }
}

// ─── helpers ──────────────────────────────────────────────────────────────────

function cacheKey(method, url, data, options = {}) {
    let dataKey = "";
    if (data != null) {
        dataKey = JSON.stringify(data);
    }
    // a bit of the csrf token, so another account doesn't get this one's answers
    const session = (getCsrfToken() ?? "").slice(0, 8);
    let key = `${session}:${method}:${url}:${dataKey}`;
    for (const fn of hooksFor("cacheKey", options)) {
        const next = fn(key, { method, url, data });
        if (typeof next === "string") {
            key = next;
        }
    }
    return key;
}

function getLoaderEl() {
    return document.getElementById("request-loader");
}

function showLoader() {
    getLoaderEl()?.classList.remove("loader-hidden");
}

function hideLoader() {
    getLoaderEl()?.classList.add("loader-hidden");
}

function toJson(data) {
    return JSON.stringify(data, getCircularReplacer());
}

// a form only has text in it, so just the files are fields of their own. the rest is one json field,
// php reads that back and gets the same $_POST as without a file
function toFormData(data) {
    const form = new FormData();
    const rest = takeFiles(data, "", form, []);
    if (rest !== undefined) {
        form.append(JSON_FIELD, toJson(rest));
    }
    return form;
}

// puts every file in the form, named like php wants it (photos[0][image]), and gives back what's left
function takeFiles(value, name, form, parents) {
    if (value instanceof Blob) {
        form.append(name, value);
        return undefined;
    }
    if (value === null || typeof value !== "object" || typeof value.toJSON === "function") {
        return value;
    }
    if (parents.includes(value)) {
        return undefined;
    }

    const rest = Array.isArray(value) ? [] : {};
    let left = false;
    let empty = true;
    for (const [key, item] of Object.entries(value)) {
        let itemName = key;
        if (name !== "") {
            itemName = `${name}[${key}]`;
        }
        rest[key] = takeFiles(item, itemName, form, [...parents, value]);
        empty = false;
        if (rest[key] !== undefined) {
            left = true;
        }
    }

    // it only had files in it
    if (left === false && empty === false) {
        return undefined;
    }
    return rest;
}

function isSameOrigin(url) {
    return new URL(url, window.location.href).origin === window.location.origin;
}

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta === null) {
        return null;
    }
    return meta.getAttribute("content");
}

// ─── error toasts ─────────────────────────────────────────────────────────────

const errorToasts = new Map();

// the same text doesn't pile up while it's still on the page
function errorToast(content, buttons = {}) {
    if (errorToasts.get(content)?.isConnected === true) {
        return;
    }
    errorToasts.set(content, PushToast({ theme: "error", content, buttons }));
}

// browsers abort running requests when the page is being left, that's not worth a toast
let leftAt = 0;

if (typeof window !== "undefined") {
    window.addEventListener("beforeunload", (event) => {
        // the page router sends fake ones
        if (event.isTrusted) {
            leftAt = Date.now();
        }
    });
}

// toasts for not getting an answer at all, gives back the error to throw
function networkError(cause, options) {
    const toast = options.toast !== false;
    if (toast && Date.now() - leftAt >= LEAVING_MS) {
        errorToast(Requests.strings.network_error);
    }
    const error = new RequestError("Network error", { shown: toast });
    error.cause = cause;
    return error;
}

// toasts for a status of 400 or more, gives back the error to throw
function httpError(message, status, body, url, options) {
    const label = HTTP_ERROR_LABELS[status] ?? "HTTP error " + status;
    const toast = options.toast !== false;
    if (toast) {
        let text = Requests.strings.http_error;
        if (status === 413) {
            text = Requests.strings.file_too_big;
        } else if (typeof body?.message === "string" && body.message !== "") {
            text = body.message;
        } else {
            const path = new URL(url, window.location.href).pathname;
            text = text.replace("{label}", label).replace("{url}", () => path);
        }
        errorToast(text);
    }
    return new RequestError(message ?? label, { status, body, shown: toast });
}

// ─── alerts ───────────────────────────────────────────────────────────────────

// messages php sends that aren't text to show. without an alert next to them they count as one
const MESSAGE_ALERTS = {
    backend_error: "system_error",
    no_permission: "restricted",
    rate_limited: "rate_limited",
    maintenance: "maintenance",
};

// null when the page handles the response itself
function alertOf(data) {
    if (typeof data?.success === "undefined") {
        return null;
    }
    if (typeof data.alert === "string" && data.alert !== "") {
        return data.alert;
    }
    if (Object.hasOwn(MESSAGE_ALERTS, data.message)) {
        return MESSAGE_ALERTS[data.message];
    }
    // the numbers from before alerts
    if (data.success === -1) {
        return "system_error";
    }
    if (data.success === -2) {
        return "message";
    }
    return null;
}

function alertText(alert, data) {
    const message = data.message;
    // -1 never had text for the visitor in it
    if (data.success === -1) {
        return Requests.strings.system_error;
    }
    if (typeof message === "string" && message !== "" && Object.hasOwn(MESSAGE_ALERTS, message) === false) {
        return message;
    }
    return Requests.strings[alert] ?? Requests.strings.message;
}

function alertButtons(alert, data) {
    if (alert === "system_error") {
        return { [Requests.strings.more_info]: () => showBackendError(data.content) };
    }
    if (alert === "logged_out") {
        const here = window.location.pathname + window.location.search;
        return {
            [Requests.strings.log_in]: () => {
                window.location.href = "/login?next=" + encodeURIComponent(here);
            },
        };
    }
    if (alert === "page_expired") {
        return { [Requests.strings.reload]: () => window.location.reload() };
    }
    return {};
}

/**
 * tells the visitor, or runs the site's own handlers.
 * throws for everything but "message", callers can still look at that one
 */
function handleAlert(alert, data, status, options) {
    const handlers = alertHandlers.get(alert) ?? [];
    for (const fn of [...handlers]) {
        fn(data);
    }
    const toast = options.toast !== false;
    if (handlers.length === 0 && toast) {
        errorToast(alertText(alert, data), alertButtons(alert, data));
    }

    if (alert === "message") {
        return;
    }
    let body = data;
    if (alert === "system_error") {
        body = data.content;
    }
    throw new RequestError(alert, { status, body, shown: toast });
}

function showBackendError(content) {
    const outer = D2.Div("backend-error");
    const overlay = new Overlay(outer);

    D2._currentParent = outer;
    for (const field of ["errno", "errstr", "errfile", "errline"]) {
        D2.Text("h1", field);
        D2.Text("pre", String(content?.[field] ?? "").replace("\\n", "\n"));
    }
    const close = D2.Button(Requests.strings.close);
    D2._currentParent = null;

    close.addEventListener("click", () => overlay.remove());
}

const HTTP_ERROR_LABELS = {
    400: "Bad Request",
    401: "Unauthorized",
    403: "Forbidden",
    404: "Not Found",
    413: "Content Too Large",
    503: "Service Unavailable",
};

// throws or toasts for alerts and http errors, returns the data otherwise
function handleResponse(resp, isJson) {
    const alert = alertOf(resp.data);
    if (alert !== null) {
        handleAlert(alert, resp.data, resp.status, resp.req.options);
        return resp.data;
    }

    // nginx's own error pages, or php dying before it could answer
    if (resp.status >= 500 && isJson === false) {
        const content = { errno: resp.status, errstr: "The server answered without any json" };
        const data = { success: false, alert: "system_error", message: "", content };
        handleAlert("system_error", data, resp.status, resp.req.options);
    }

    if (resp.status >= 400) {
        throw httpError(null, resp.status, resp.data, resp.req.url, resp.req.options);
    }

    return resp.data;
}

// ─── response unpacker ────────────────────────────────────────────────────────

function castValue(value, type) {
    if (value === null) return null;
    switch (type) {
        case "integer": return parseInt(value, 10);
        case "double": return parseFloat(value);
        default: return value; // string, etc
    }
}

function unpack(val) {
    if (val === null || typeof val !== "object") return val;
    if (Array.isArray(val)) return val.map(unpack);
    if (val._t) {
        return val.d.map(row =>
            Object.fromEntries(val.k.map((k, i) => [k, castValue(unpack(row[i]), val.types?.[i])]))
        );
    }
    return Object.fromEntries(Object.entries(val).map(([k, v]) => [k, unpack(v)]));
}

// ─── sleep ────────────────────────────────────────────────────────────────────

function sleep(ms) {
    return new Promise((r) => setTimeout(r, ms));
}

// ─── core request ─────────────────────────────────────────────────────────────

function readJsonField(form) {
    return JSON.parse(form.get(JSON_FIELD) ?? "{}");
}

function addExtraData(body, extra) {
    if (extra == null) {
        return body;
    }
    if (body instanceof FormData) {
        const added = toFormData(extra);
        const json = { ...readJsonField(body), ...readJsonField(added) };
        for (const key of Object.keys(extra)) {
            body.delete(key);
        }
        for (const [key, value] of added) {
            body.append(key, value);
        }
        body.set(JSON_FIELD, toJson(json));
        return body;
    }
    return { ...(body ?? {}), ...extra };
}

async function sendOnce(req, retries, signal, onProgress) {
    const isFormData = req.body instanceof FormData;
    const headers = new Headers(req.headers);

    if (req.body && !isFormData) {
        headers.set("Content-Type", "application/json");
    }

    let requestBody;
    if (req.body) {
        if (isFormData) {
            requestBody = req.body;
        } else {
            requestBody = toJson(req.body);
        }
    }

    // upload progress requires xhr
    const makeFetcher = () => {
        if (onProgress) {
            return xhrFetch(req.method, req.url, requestBody, headers, signal, onProgress);
        }
        return fetch(req.url, { method: req.method, headers, body: requestBody, signal });
    };

    let attempt = 0;
    let lastError;

    while (attempt <= retries) {
        try {
            return await makeFetcher();
        } catch (err) {
            if (err?.name === "AbortError") throw err;
            lastError = err;
            // xhr errors aren't retried
            if (err instanceof RequestError) break;
            attempt++;
            if (attempt <= retries) {
                await sleep(200 * attempt); // simple backoff
            }
        }
    }

    throw networkError(lastError, req.options);
}

/**
 * @param {string} method
 * @param {string} url
 * @param {object|FormData|null} body
 * @param {object} options
 * @param {Record<string,string>} [options.headers]
 * @param {AbortSignal}           [options.signal]
 * @param {number}                [options.retries]   number of retry attempts on network failure
 * @param {(fraction: number, event: ProgressEvent) => void} [options.onProgress]
 * @param {{request?: Function|Function[], received?: Function|Function[], response?: Function|Function[], cacheKey?: Function|Function[]}} [options.hooks]
 * @param {boolean}               [options.csrf]      set false to skip the X-CSRF-Token header
 * @param {boolean}               [options.toast]     set false for no toast when it fails, for background requests
 */
async function doRequest(method, url, body = null, options = {}) {
    const {
        headers = {},
        signal,
        retries = DEFAULT_RETRY_COUNT,
        onProgress,
    } = options;

    showLoader();
    const timing = new Timings(`${method} ${url}`);

    try {
        const req = { method, url, body, headers: new Headers(headers), options };

        if (options.csrf !== false && req.headers.has("X-CSRF-Token") === false && isSameOrigin(url)) {
            const token = getCsrfToken();
            if (token !== null) {
                req.headers.set("X-CSRF-Token", token);
            }
        }

        for (const fn of hooksFor("request", options)) {
            await fn(req);
        }

        let hookRetries = 0;

        while (true) {
            const response = await sendOnce(req, retries, signal, onProgress);
            let text;
            try {
                text = await response.text();
            } catch (err) {
                if (err?.name === "AbortError") throw err;
                throw networkError(err, options);
            }

            let data;
            let isJson = true;
            try {
                data = JSON.parse(text);
                if (data && data.content) data.content = ReadObjects(unpack(data.content));
            } catch {
                data = text; // non-json response
                isJson = false;
            }

            const resp = { status: response.status, text, data, req };

            for (const fn of hooksFor("received", options)) {
                fn(resp);
            }

            let retryWith = null;
            const ctx = {
                req,
                attempt: hookRetries,
                Retry: (extra = {}) => ({ retry: true, extra }),
            };
            for (const fn of hooksFor("response", options)) {
                const result = await fn(resp, ctx);
                if (result && result.retry === true) {
                    retryWith = result;
                    break;
                }
            }

            if (retryWith !== null && hookRetries < MAX_HOOK_RETRIES) {
                hookRetries++;
                req.body = addExtraData(req.body, retryWith.extra);
                continue;
            }

            return handleResponse(resp, isJson);
        }
    } finally {
        timing.End();
        hideLoader();
    }
}

// ─── xhr shim for upload progress ─────────────────────────────────────────────

function xhrFetch(method, url, body, headers, signal, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open(method, url);

        headers.forEach((value, key) => xhr.setRequestHeader(key, value));

        if (signal) {
            signal.addEventListener("abort", () => xhr.abort());
        }

        if (xhr.upload && onProgress) {
            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable) onProgress(e.loaded / e.total, e);
            };
        }

        xhr.onload = () => {
            resolve({
                status: xhr.status,
                text: () => Promise.resolve(xhr.responseText),
            });
        };

        xhr.onerror = () => reject(new RequestError("XHR network error"));
        xhr.onabort = () => reject(new DOMException("Aborted", "AbortError"));

        xhr.send(body ?? null);
    });
}

// leaves out things that are inside themselves. the same object in two places is fine
function getCircularReplacer() {
    const parents = [];
    return function (key, value) {
        if (typeof value !== "object" || value === null) {
            return value;
        }
        // "this" is what the value is in
        while (parents.length > 0 && parents.at(-1) !== this) {
            parents.pop();
        }
        if (parents.includes(value)) {
            return undefined;
        }
        parents.push(value);
        return value;
    };
}

// ─── public api ───────────────────────────────────────────────────────────────

/**
 * basic request
 */
export async function DoRequest(method, url, data = null, options = {}) {
    return doRequest(method, url, data, options);
}

/**
 * shows a full-screen loader overlay while the request runs
 */
export async function DoRequestWithLoader(method, url, data, loadingText, options = {}) {
    const overlay = new LoaderOverlay(loadingText);
    try {
        const resp = await doRequest(method, url, data, options);
        overlay.remove();
        return resp;
    } catch (err) {
        overlay.remove();
        throw err;
    }
}

/**
 * like DoRequest, but there can be files anywhere in data. with optional progress callback
 */
export async function DoRequestWithFile(method, url, data = {}, options = {}) {
    return doRequest(method, url, toFormData(data), options);
}

/**
 * raw PUT of a file to a presigned bucket url, with optional progress callback.
 * no envelope, the bucket just answers with a status
 */
export async function UploadToSignedUrl(url, file, contentType, onProgress = () => {}, options = {}) {
    const headers = new Headers();
    headers.set("Content-Type", contentType);

    let response;
    try {
        response = await xhrFetch("PUT", url, file, headers, undefined, onProgress);
    } catch (err) {
        if (err?.name === "AbortError") throw err;
        throw networkError(err, options);
    }
    if (response.status < 200 || response.status >= 300) {
        throw httpError("Upload failed", response.status, null, url, options);
    }
}

/**
 * cached get, deduplicates in-flight requests for the same url+data, persists via indexeddb
 */
export async function DoRequestCache(method, url, data = null, ttl = DEFAULT_CACHE_TTL, options = {}) {
    const key = cacheKey(method, url, data, options);
    const now = Date.now();

    // safari's storage breaks sometimes, then it's a normal request
    let db = null;
    let cached = null;
    try {
        db = await openDB();
        cached = await getFromDB(db, key);
    } catch (e) {
        console.warn("Couldn't read the request cache", e);
    }

    // old ones are replaced further down
    if (cached && now - cached.timestamp < ttl * 1000) {
        // indexeddb only keeps the data, not the classes
        if (cached.response?.content) {
            cached.response.content = ReadObjects(cached.response.content);
        }
        return cached.response;
    }

    // a quiet request can't be shared with one that should toast
    let flight = key;
    if (options.toast === false) {
        flight = "quiet:" + key;
    }
    if (inFlight.has(flight)) return inFlight.get(flight);

    const promise = doRequest(method, url, data, options).then(async (response) => {
        if (response?.success === true && db !== null) {
            try {
                await putInDB(db, key, { timestamp: now, expires: now + ttl * 1000, response });
            } catch (e) {
                console.warn("Couldn't save to the request cache", e);
            }
        }
        inFlight.delete(flight);
        return response;
    }).catch((err) => {
        inFlight.delete(flight);
        throw err;
    });

    inFlight.set(flight, promise);
    return promise;
}

/**
 * manually bust a cache entry
 */
export function BustCache(method, url, data = null, options = {}) {
    // fire and forget is fine here
    openDB().then(db => deleteFromDB(db, cacheKey(method, url, data, options))).catch((e) => {
        console.warn("Couldn't clear the request cache", e);
    });
}
