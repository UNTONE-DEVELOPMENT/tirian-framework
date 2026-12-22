import { D2 } from "./d2.js";
import { Overlay } from "./ui/overlay.js";
import { LoaderOverlay } from "./ui/loader-overlay.js";
import { deleteFromDB, getFromDB, openDB, putInDB } from "./utils/indexeddb.js";
import { PushToast } from "./ui/toasts.js";

const DEFAULT_RETRY_COUNT = 0;
const DEFAULT_CACHE_TTL = 5; // seconds
const MAX_HOOK_RETRIES = 2;

// ─── in-flight deduplication ──────────────────────────────────────────────────

const inFlight = new Map();

// ─── hooks ────────────────────────────────────────────────────────────────────

const globalHooks = {
    request: [],
    response: [],
    cacheKey: [],
};

const messageHandlers = new Map();

export class Requests {
    // default texts, replace any of these to change them
    static strings = {
        no_permission: "Your account is not currently allowed to do this action.",
        rate_limited: "Slow down! You are being rate limited.",
        backend_error: "Unknown backend error, please contact support",
        more_info: "More Info",
        close: "close",
    };

    // "request": fn(req), may change req.url, req.body, req.headers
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

    // runs when an envelope comes back with this message, replaces the default toast
    static OnMessage(message, fn) {
        if (messageHandlers.has(message) === false) {
            messageHandlers.set(message, []);
        }
        messageHandlers.get(message).push(fn);
        return () => {
            const list = messageHandlers.get(message);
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
    let key = `${method}:${url}:${dataKey}`;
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

function toFormData(data) {
    const form = new FormData();
    for (const [key, value] of Object.entries(data)) {
        if (value instanceof File || value instanceof Blob) {
            form.append(key, value);
        } else if (Array.isArray(value)) {
            value.forEach((item, i) => form.append(`${key}[${i}]`, item));
        } else {
            form.append(key, value);
        }
    }
    return form;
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

/**
 * handles the standardised { success, message, content } envelope
 * throws or toasts for known error states, returns data otherwise
 */
function handleEnvelope(data) {
    if (typeof data?.success === "undefined") return data;

    let handled = false;
    if (typeof data.message === "string" && messageHandlers.has(data.message)) {
        for (const fn of messageHandlers.get(data.message)) {
            fn(data);
            handled = true;
        }
    }

    if (data.message === "no_permission") {
        if (!handled) {
            PushToast({ theme: "error", content: Requests.strings.no_permission });
        }
        throw new RequestError("no_permission", { shown: true });
    }

    if (data.message === "rate_limited") {
        if (!handled) {
            PushToast({ theme: "error", content: Requests.strings.rate_limited });
        }
        throw new RequestError("rate_limited", { shown: true });
    }

    if (data.success === -1) {
        PushToast({
            theme: "error",
            content: Requests.strings.backend_error,
            buttons: {
                [Requests.strings.more_info]: () => showBackendError(data.content),
            },
        });
        throw new RequestError("backend_error", { body: data.content, shown: true });
    }

    if (data.success === -2) {
        if (!handled) {
            PushToast({ theme: "error", content: data.message });
        }
        // not thrown, callers can still inspect data.success if needed
    }

    return data;
}

function showBackendError(content) {
    const outer = D2.Div("backend-error");
    const overlay = new Overlay(outer);

    D2._currentParent = outer;
    for (const field of ["errno", "errstr", "errfile", "errline"]) {
        D2.Text("h1", field);
        D2.Text("pre", String(content[field] ?? "").replace("\\n", "\n"));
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
    503: "Service Unavailable",
};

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

function addExtraData(body, extra) {
    if (extra == null) {
        return body;
    }
    if (body instanceof FormData) {
        for (const [key, value] of Object.entries(extra)) {
            body.set(key, value);
        }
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
            requestBody = JSON.stringify(req.body, getCircularReplacer());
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
            if (err instanceof RequestError) throw err;
            if (err?.name === "AbortError") throw err;
            lastError = err;
            attempt++;
            if (attempt <= retries) {
                await sleep(200 * attempt); // simple backoff
            }
        }
    }

    throw lastError ?? new RequestError("Network error");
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
 * @param {{request?: Function|Function[], response?: Function|Function[], cacheKey?: Function|Function[]}} [options.hooks]
 * @param {boolean}               [options.csrf]      set false to skip the X-CSRF-Token header
 */
async function doRequest(method, url, body = null, options = {}) {
    const {
        headers = {},
        signal,
        retries = DEFAULT_RETRY_COUNT,
        onProgress,
    } = options;

    showLoader();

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
            const text = await response.text();

            let data;
            try {
                data = JSON.parse(text);
                if (data && data.content) data.content = unpack(data.content);
            } catch {
                data = text; // non-json response
            }

            const resp = { status: response.status, text, data, req };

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

            if (HTTP_ERROR_LABELS[resp.status]) {
                throw new RequestError(HTTP_ERROR_LABELS[resp.status], { status: resp.status, body: data });
            }

            if (typeof data === "string") {
                return data;
            }

            return handleEnvelope(data);
        }
    } finally {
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

function getCircularReplacer() {
    const seen = new WeakSet();
    return (key, value) => {
        if (typeof value === "object" && value !== null) {
            if (seen.has(value)) return;
            seen.add(value);
        }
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
 * multipart/form-data upload, with optional progress callback
 */
export async function DoRequestWithFile(method, url, data = {}, options = {}) {
    return doRequest(method, url, toFormData(data), options);
}

/**
 * raw PUT of a file to a presigned bucket url, with optional progress callback.
 * no envelope, the bucket just answers with a status
 */
export async function UploadToSignedUrl(url, file, contentType, onProgress = () => {}) {
    const headers = new Headers();
    headers.set("Content-Type", contentType);

    const response = await xhrFetch("PUT", url, file, headers, undefined, onProgress);
    if (response.status < 200 || response.status >= 300) {
        throw new RequestError("Upload failed", { status: response.status });
    }
}

/**
 * cached get, deduplicates in-flight requests for the same url+data, persists via indexeddb
 */
export async function DoRequestCache(method, url, data = null, ttl = DEFAULT_CACHE_TTL, options = {}) {
    const key = cacheKey(method, url, data, options);
    const now = Date.now();

    const db = await openDB();
    const cached = await getFromDB(db, key);

    if (cached) {
        if (now - cached.timestamp < ttl * 1000) return cached.response;
        await deleteFromDB(db, key);
    }

    if (inFlight.has(key)) return inFlight.get(key);

    const promise = doRequest(method, url, data, options).then(async (response) => {
        if (response?.success !== -2) {
            await putInDB(db, key, { timestamp: now, response });
        }
        inFlight.delete(key);
        return response;
    }).catch((err) => {
        inFlight.delete(key);
        throw err;
    });

    inFlight.set(key, promise);
    return promise;
}

/**
 * manually bust a cache entry
 */
export function BustCache(method, url, data = null, options = {}) {
    // fire and forget is fine here
    openDB().then(db => deleteFromDB(db, cacheKey(method, url, data, options)));
}
