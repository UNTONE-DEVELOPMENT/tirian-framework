import "../css/image-cropper.css";
import { D2 } from "../d2.js";
import { Overlay } from "./overlay.js";
import { PushToast } from "./toasts.js";
import { CropStrings } from "./image-cropper.js";

// in screen pixels
const CORNER_SIZE = 14;
const CORNER_GRAB = 20;
const MIN_CROP = 10;

const EXTENSIONS = {
    "image/jpeg": "jpg",
    "image/png": "png",
    "image/webp": "webp",
};

export class ImageCropper {
    // in image pixels
    crop = null;
    // the corner that stays put while resizing or drawing a new crop
    anchor = null;
    moveOffset = null;
    cropBefore = null;

    constructor(file, options = {}) {
        this.file = file;
        this.shape = options.shape ?? "rectangle";
        this.ratio = options.ratio ?? null;
        if (this.shape === "circle" && this.ratio === null) {
            this.ratio = 1;
        }

        this.canvas = D2.Custom("canvas", "image-cropper-canvas");
        this.ctx = this.canvas.getContext("2d");
    }

    // throws when the browser can't open the image
    async Load() {
        this.url = URL.createObjectURL(this.file);
        this.img = new Image();

        try {
            await new Promise((resolve, reject) => {
                this.img.onload = resolve;
                this.img.onerror = () => reject(new Error("Could not open the image"));
                this.img.src = this.url;
            });
        } catch (e) {
            URL.revokeObjectURL(this.url);
            throw e;
        }

        this.imgWidth = this.img.naturalWidth;
        this.imgHeight = this.img.naturalHeight;
        this.canvas.style.setProperty("--ratio", this.imgWidth / this.imgHeight);
        this.setDefaultCrop();

        this.canvas.addEventListener("pointerdown", (e) => this.onPointerDown(e));
        this.canvas.addEventListener("pointermove", (e) => this.onPointerMove(e));
        this.canvas.addEventListener("pointerup", () => this.onPointerUp());
        this.canvas.addEventListener("pointercancel", () => this.onPointerUp());

        // also runs once when the canvas gets on the page
        this.resizeObserver = new ResizeObserver(() => {
            this.resizeCanvas();
            this.draw();
        });
        this.resizeObserver.observe(this.canvas);
    }

    Destroy() {
        this.resizeObserver.disconnect();
        URL.revokeObjectURL(this.url);
    }

    setDefaultCrop() {
        let w = this.imgWidth;
        let h = this.imgHeight;

        // as large as possible within the image
        if (this.ratio !== null) {
            h = w / this.ratio;
            if (h > this.imgHeight) {
                h = this.imgHeight;
                w = h * this.ratio;
            }
        }

        this.crop = {
            x: (this.imgWidth - w) / 2,
            y: (this.imgHeight - h) / 2,
            w,
            h
        };
    }

    resizeCanvas() {
        const dpr = window.devicePixelRatio || 1;
        this.canvas.width = this.canvas.clientWidth * dpr;
        this.canvas.height = this.canvas.clientHeight * dpr;
        this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    draw() {
        const ctx = this.ctx;
        // not getBoundingClientRect, that one's off while the overlay scales in
        const width = this.canvas.clientWidth;
        const height = this.canvas.clientHeight;
        const scale = width / this.imgWidth;

        ctx.clearRect(0, 0, width, height);
        ctx.drawImage(this.img, 0, 0, width, height);

        const x = this.crop.x * scale;
        const y = this.crop.y * scale;
        const w = this.crop.w * scale;
        const h = this.crop.h * scale;

        const outline = new Path2D();
        if (this.shape === "circle") {
            outline.arc(x + w / 2, y + h / 2, Math.min(w, h) / 2, 0, Math.PI * 2);
        } else {
            outline.rect(x, y, w, h);
        }

        // dark outside the crop
        const outside = new Path2D();
        outside.rect(0, 0, width, height);
        outside.addPath(outline);
        ctx.fillStyle = "#000a";
        ctx.fill(outside, "evenodd");

        ctx.strokeStyle = "#fff";
        ctx.strokeStyle = getComputedStyle(this.canvas).getPropertyValue("--t-accent").trim();
        ctx.lineWidth = 3;
        ctx.stroke(outline);

        ctx.fillStyle = "#fff";
        ctx.lineWidth = 2;
        for (const corner of [[x, y], [x + w, y], [x, y + h], [x + w, y + h]]) {
            ctx.beginPath();
            ctx.arc(corner[0], corner[1], CORNER_SIZE / 2, 0, Math.PI * 2);
            ctx.fill();
            ctx.stroke();
        }
    }

    // how many image pixels one screen pixel is
    getScale() {
        return this.imgWidth / this.canvas.getBoundingClientRect().width;
    }

    // kept inside the image, so whatever is drawn towards it fits too
    getPointerPos(e) {
        const rect = this.canvas.getBoundingClientRect();
        const scale = this.getScale();
        const x = (e.clientX - rect.left) * scale;
        const y = (e.clientY - rect.top) * scale;
        return {
            x: Math.max(0, Math.min(x, this.imgWidth)),
            y: Math.max(0, Math.min(y, this.imgHeight))
        };
    }

    getCornerAt(pos) {
        const { x, y, w, h } = this.crop;
        const size = CORNER_GRAB * this.getScale();
        const corners = {
            tl: [x, y],
            tr: [x + w, y],
            bl: [x, y + h],
            br: [x + w, y + h]
        };
        for (const key in corners) {
            const [cx, cy] = corners[key];
            if (Math.abs(pos.x - cx) < size && Math.abs(pos.y - cy) < size) return key;
        }
        return null;
    }

    isInsideCrop(pos) {
        const { x, y, w, h } = this.crop;
        return pos.x > x && pos.x < x + w && pos.y > y && pos.y < y + h;
    }

    onPointerDown(e) {
        if (!e.isPrimary || e.button !== 0) return;
        // keeps getting events when the pointer leaves the canvas
        this.canvas.setPointerCapture(e.pointerId);

        const pos = this.getPointerPos(e);
        const { x, y, w, h } = this.crop;
        this.cropBefore = { x, y, w, h };

        const corner = this.getCornerAt(pos);
        if (corner !== null) {
            switch (corner) {
                case "tl": this.anchor = { x: x + w, y: y + h }; break;
                case "tr": this.anchor = { x: x, y: y + h }; break;
                case "bl": this.anchor = { x: x + w, y: y }; break;
                case "br": this.anchor = { x: x, y: y }; break;
            }
        } else if (this.isInsideCrop(pos)) {
            this.moveOffset = { x: pos.x - x, y: pos.y - y };
        } else {
            this.anchor = pos;
        }
    }

    onPointerMove(e) {
        if (!e.isPrimary) return;
        const pos = this.getPointerPos(e);

        if (this.anchor !== null) {
            this.resizeTo(pos);
            this.draw();
        } else if (this.moveOffset !== null) {
            const x = pos.x - this.moveOffset.x;
            const y = pos.y - this.moveOffset.y;
            this.crop.x = Math.max(0, Math.min(x, this.imgWidth - this.crop.w));
            this.crop.y = Math.max(0, Math.min(y, this.imgHeight - this.crop.h));
            this.draw();
        } else {
            this.updateCursor(pos);
        }
    }

    onPointerUp() {
        // too small to be on purpose, a click outside the crop mostly
        const min = MIN_CROP * this.getScale();
        if (this.anchor !== null && (this.crop.w < min || this.crop.h < min)) {
            this.crop = this.cropBefore;
            this.draw();
        }

        this.anchor = null;
        this.moveOffset = null;
        this.cropBefore = null;
    }

    resizeTo(pos) {
        let w = Math.abs(pos.x - this.anchor.x);
        let h = Math.abs(pos.y - this.anchor.y);

        // only ever shrinks one side, so it can't end up outside the image
        if (this.ratio !== null) {
            if (w > h * this.ratio) {
                w = h * this.ratio;
            } else {
                h = w / this.ratio;
            }
        }

        let x = this.anchor.x;
        let y = this.anchor.y;
        if (pos.x < this.anchor.x) x -= w;
        if (pos.y < this.anchor.y) y -= h;
        this.crop = { x, y, w, h };
    }

    updateCursor(pos) {
        const corner = this.getCornerAt(pos);
        if (corner === "tl" || corner === "br") {
            this.canvas.style.cursor = "nwse-resize";
        } else if (corner !== null) {
            this.canvas.style.cursor = "nesw-resize";
        } else if (this.isInsideCrop(pos)) {
            this.canvas.style.cursor = "move";
        } else {
            this.canvas.style.cursor = "crosshair";
        }
    }

    // null when the browser couldn't make it
    async GetFile() {
        const x = Math.round(this.crop.x);
        const y = Math.round(this.crop.y);
        const w = Math.max(1, Math.min(Math.round(this.crop.w), this.imgWidth - x));
        const h = Math.max(1, Math.min(Math.round(this.crop.h), this.imgHeight - y));

        // nothing cut off, no reason to compress it again
        if (w === this.imgWidth && h === this.imgHeight) {
            return this.file;
        }

        const canvas = D2.Custom("canvas");
        canvas.width = w;
        canvas.height = h;
        canvas.getContext("2d").drawImage(this.img, x, y, w, h, 0, 0, w, h);

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, this.file.type, 0.92));
        if (blob === null) {
            return null;
        }
        return new File([blob], this.getFileName(blob.type), {
            type: blob.type,
            lastModified: this.file.lastModified
        });
    }

    // browsers give a png for types they can't write, the name has to match then
    getFileName(type) {
        const name = this.file.name || "image";
        if (type === this.file.type && this.file.name) {
            return name;
        }
        return name.replace(/\.[^.]+$/, "") + "." + EXTENSIONS[type];
    }
}

export class ImageCropperOverlay {
    constructor(cropper, title, onDone) {
        this.cropper = cropper;
        this.onDone = onDone;

        const panel = D2.Div("basic-modal image-cropper", () => {
            D2.Text("h1", title);
            D2.Div("image-cropper-area", cropper.canvas);
            D2.Div("buttons", () => {
                D2.Button(CropStrings.cancel, "", () => this.close(null));
                D2.Button(CropStrings.skip, "", () => this.close(cropper.file));
                D2.Button(CropStrings.confirm, "cta", () => this.confirm());
            });
        });

        this.overlay = new Overlay(panel);
        // letting go of a drag outside the popup would count as a click off
        this.overlay.allowclickoff = false;
    }

    async confirm() {
        const file = await this.cropper.GetFile();
        if (file === null) {
            PushToast({ theme: "error", content: CropStrings.failed });
            return;
        }
        this.close(file);
    }

    close(result) {
        this.cropper.Destroy();
        this.overlay.remove();
        this.onDone(result);
    }
}
