import sharp from "sharp";
import { readFile, unlink, writeFile } from "node:fs/promises";
import { Service } from "tirian-services";

const FOLDER = "media/";
const CONTENT_TYPES = {
    jpg: "image/jpeg",
    png: "image/png",
    gif: "image/gif",
    webp: "image/webp",
};

// how many files are worked on at once
const PARALLEL = 4;

// makes the sizes Media queued, php only stores the original and says which sizes it wants
// Ready on a size row: 0 queued, 1 processing, 10 done, -1 failed
export default class MediaProcessor extends Service {
    interval = 500;

    // hashes being worked on right now
    #working = new Set();

    async Start() {
        // anything claimed when the processor last stopped never got made
        await this.Db()`UPDATE Tirian_Media_Sizes SET Ready = 0 WHERE Ready = 1`;
    }

    async Tick() {
        const free = PARALLEL - this.#working.size;
        if (free <= 0) {
            return;
        }

        const rows = await this.Db()`SELECT DISTINCT Hash FROM Tirian_Media_Sizes WHERE Ready = 0 LIMIT 50`;
        for (const row of rows) {
            if (this.#working.size >= PARALLEL) {
                break;
            }
            if (this.#working.has(row.Hash)) {
                continue;
            }

            this.#working.add(row.Hash);
            this.Process(row.Hash).finally(() => {
                this.#working.delete(row.Hash);
            });
        }
    }

    // the same lock php takes in Media::Upload and Media::Delete, so a file isn't deleted halfway through
    async Process(hash) {
        const connection = await this.Db().reserve();
        try {
            const [lock] = await connection`SELECT GET_LOCK(${"media_" + hash.substring(0, 50)}, 0) AS Got`;
            if (lock.Got != 1) {
                return;
            }
            try {
                await this.ProcessLocked(connection, hash);
            } catch (e) {
                this.Error("Could not process " + hash + ": " + (e.stack ?? e));
                await connection`UPDATE Tirian_Media_Sizes SET Ready = -1 WHERE Hash = ${hash} AND Ready = 1`;
            } finally {
                await connection`SELECT RELEASE_LOCK(${"media_" + hash.substring(0, 50)})`;
            }
        } finally {
            connection.release();
        }
    }

    async ProcessLocked(db, hash) {
        await db`UPDATE Tirian_Media_Sizes SET Ready = 1 WHERE Hash = ${hash} AND Ready = 0`;
        const claimed = await db`SELECT * FROM Tirian_Media_Sizes WHERE Hash = ${hash} AND Ready = 1`;
        if (claimed.length == 0) {
            return;
        }

        const [original] = await db`SELECT * FROM Tirian_Media_Sizes WHERE Hash = ${hash} AND Original = 1 LIMIT 1`;
        if (original === undefined) {
            throw new Error("no original row");
        }

        const file = await this.GetFile(hash, original);
        const measured = await this.Measure(file);

        // always overwritten, sharp knows better than the header php read
        if (original.Ready != 10) {
            const perceptualHash = await this.PerceptualHash(file);
            await db`UPDATE Tirian_Media SET Perceptual_Hash = CONV(${perceptualHash}, 16, 10) WHERE Hash = ${hash}`;
        }

        const done = await db`SELECT * FROM Tirian_Media_Sizes WHERE Hash = ${hash} AND Ready = 10 AND Original = 0`;

        for (const row of claimed) {
            if (row.Original == 1) {
                continue;
            }

            const fit = this.FitInside(measured, row);

            // two boxes can come out the same size, only one file is needed
            if (this.HasSize(done, fit, row.Format)) {
                await db`DELETE FROM Tirian_Media_Sizes WHERE ID = ${row.ID}`;
                continue;
            }

            const output = await this.Resize(file, row.Format, fit.Width, fit.Height, measured.Animated);
            const name = fit.Width + "_" + fit.Height + "." + row.Format;
            await this.S3().write(FOLDER + hash + "/" + name, output, { type: CONTENT_TYPES[row.Format] });

            await db`UPDATE Tirian_Media_Sizes SET Width = ${fit.Width}, Height = ${fit.Height}, Ready = 10 WHERE ID = ${row.ID}`;
            done.push({ Width: fit.Width, Height: fit.Height, Format: row.Format });
        }

        // only marked done at the end, so a pass that fails partway gets picked up again
        await db`UPDATE Tirian_Media_Sizes SET Width = ${measured.Width}, Height = ${measured.Height}, Ready = 10 WHERE ID = ${original.ID}`;

        // nothing else queued, the temp copy isn't needed anymore
        const [left] = await db`SELECT COUNT(*) AS Count FROM Tirian_Media_Sizes WHERE Hash = ${hash} AND Ready IN (0, 1)`;
        if (left.Count == 0) {
            try {
                await unlink(this.TempPath(hash));
            } catch {
            }
        }

        this.Log("Processed " + hash);
    }

    TempPath(hash) {
        return this.StoragePath("media/" + hash);
    }

    // php leaves a copy in storage so it doesn't have to be downloaded again
    async GetFile(hash, original) {
        try {
            return await readFile(this.TempPath(hash));
        } catch {
        }

        const remote = this.S3().file(FOLDER + hash + "/original." + original.Format);
        const file = Buffer.from(await remote.arrayBuffer());
        await writeFile(this.TempPath(hash), file);
        return file;
    }

    HasSize(done, fit, format) {
        for (const row of done) {
            if (row.Width == fit.Width && row.Height == fit.Height && row.Format == format) {
                return true;
            }
        }
        return false;
    }

    // the real size, turned the way it's shown (phone photos are often stored sideways)
    async Measure(file) {
        const metadata = await sharp(file).metadata();

        let width = metadata.width;
        let height = metadata.height;
        if (metadata.autoOrient) {
            width = metadata.autoOrient.width;
            height = metadata.autoOrient.height;
        }

        // animated files report every frame stacked
        if (metadata.pageHeight) {
            height = metadata.pageHeight;
        }

        let animated = false;
        if (metadata.pages && metadata.pages > 1) {
            animated = true;
        }

        return { Width: width, Height: height, Animated: animated };
    }

    // what a requested box comes out as: fit inside, never bigger than the original
    // php does the exact same maths in Media::FitInside
    FitInside(original, box) {
        let scale = 1;
        if (box.Width !== null) {
            scale = Math.min(scale, box.Width / original.Width);
        }
        if (box.Height !== null) {
            scale = Math.min(scale, box.Height / original.Height);
        }
        return {
            Width: Math.max(1, Math.round(original.Width * scale)),
            Height: Math.max(1, Math.round(original.Height * scale)),
        };
    }

    async Resize(file, format, width, height, animated) {
        let keepFrames = false;
        if (animated && format == "webp") {
            keepFrames = true;
        }

        let image = sharp(file, { animated: keepFrames }).rotate().resize({ width: width, height: height, fit: "fill" });

        if (format == "webp") {
            image = image.webp({ quality: 90 });
        } else if (format == "png") {
            image = image.png({ compressionLevel: 9 });
        } else {
            // jpg has no transparency
            image = image.flatten({ background: "#ffffff" }).jpeg({ quality: 90 });
        }

        return await image.toBuffer();
    }

    // 64 bit difference hash as hex, for Media::Similar
    // shrinks to 9x8 grey, each bit says whether a pixel is brighter than the one next to it
    async PerceptualHash(file) {
        const raw = await sharp(file).rotate().flatten({ background: "#ffffff" })
            .greyscale().resize(9, 8, { fit: "fill" }).raw().toBuffer();

        let hex = "";
        for (let y = 0; y < 8; y++) {
            let byte = 0;
            for (let x = 0; x < 8; x++) {
                byte = byte << 1;
                if (raw[y * 9 + x] > raw[y * 9 + x + 1]) {
                    byte = byte | 1;
                }
            }
            hex += byte.toString(16).padStart(2, "0");
        }
        return hex;
    }
}
