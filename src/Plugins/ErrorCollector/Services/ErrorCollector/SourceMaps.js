import { TraceMap, originalPositionFor } from "@jridgewell/trace-mapping";
import { readdir, readFile, stat, unlink } from "node:fs/promises";
import path from "node:path";

const BUNDLE_POSITION = /https?:\/\/[^\s()@]+\/dist\/assets\/([\w.-]+\.js)(?:\?[^\s():]*)?:(\d+):(\d+)/g;
const CACHE_LIMIT = 20;
const KEEP_MS = 90 * 24 * 60 * 60 * 1000;

// turns positions in built files back into the real ones
// tirian/vite moves the maps into storage/sourcemaps, so visitors never get them
export class SourceMaps {
    #root;
    #folder;
    #cache = new Map();

    constructor(root) {
        this.#root = root;
        this.#folder = root + "/storage/sourcemaps";
    }

    // replaces every bundle position in the text, ones without a map stay as they are
    async Trace(text) {
        const maps = {};
        for (const match of text.matchAll(BUNDLE_POSITION)) {
            const name = match[1];
            if (maps[name] === undefined) {
                maps[name] = await this.#Load(name);
            }
        }

        return text.replace(BUNDLE_POSITION, function (whole, name, line, column) {
            if (maps[name] === null) {
                return whole;
            }
            // browsers count columns from 1, maps from 0
            const found = originalPositionFor(maps[name], { line: Math.max(1, Number(line)), column: Math.max(0, Number(column) - 1) });
            if (found.source === null) {
                return whole;
            }
            const source = path.posix.normalize("public/dist/assets/" + found.source);
            return source + ":" + found.line + ":" + (found.column + 1);
        });
    }

    async #Load(name) {
        if (this.#cache.has(name)) {
            return this.#cache.get(name);
        }

        let map = null;
        try {
            map = new TraceMap(await readFile(this.#folder + "/" + name + ".map", "utf8"));
        } catch {
            return null;
        }

        if (this.#cache.size >= CACHE_LIMIT) {
            this.#cache.delete(this.#cache.keys().next().value);
        }
        this.#cache.set(name, map);
        return map;
    }

    // people keep old tabs open, so old maps stay for a while. the current build's always stay
    async Prune() {
        let files = [];
        let manifest = "";
        try {
            files = await readdir(this.#folder);
            manifest = await readFile(this.#root + "/public/dist/.vite/manifest.json", "utf8");
        } catch {
            return;
        }

        for (const file of files) {
            if (manifest.includes(file.replace(/\.map$/, ""))) {
                continue;
            }
            const info = await stat(this.#folder + "/" + file);
            if (Date.now() - info.mtimeMs > KEEP_MS) {
                await unlink(this.#folder + "/" + file);
            }
        }
    }
}
