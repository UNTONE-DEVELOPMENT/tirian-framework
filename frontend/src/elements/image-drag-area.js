import "../css/image-drag-area.css";
import { D2 } from "../d2.js";
import { CropImage } from "../ui/image-cropper.js";
import { PushToast } from "../ui/toasts.js";

const VIDEO_EXTENSIONS = ["mp4", "mov", "webm", "mkv", "avi", "m4v"];

const DEFAULT_ICONS = {
    image: "image",
    video: "video",
    audio: "audio",
};

// "3:1" or "1.5"
function ParseRatio(text) {
    const parts = text.split(":");
    let ratio = parseFloat(parts[0]);
    if (parts.length === 2) {
        ratio = ratio / parseFloat(parts[1]);
    }
    if (!Number.isFinite(ratio) || ratio <= 0) {
        return null;
    }
    return ratio;
}

// texts can hold {name} gaps
function Fill(text, values) {
    for (const key in values) {
        text = text.replace("{" + key + "}", () => values[key]);
    }
    return text;
}

export class ImageDragArea extends HTMLElement {
    // default texts, change them with SetStrings
    static strings = {
        drag: "Drag {types} file here",
        click: "or click here to upload",
        drop: "Drop to upload?",
        remove: "Remove",
        image: "image",
        video: "video",
        audio: "audio",
        max_size: "Max size",
        max_sizes: "Max sizes",
        pasted_image: "Pasted image",
        unsupported: "\"{name}\" isn't a supported file type",
        too_large: "\"{name}\" is too large (max {size}MB)",
        crop_failed: "Failed to crop image, might be an invalid format?",
    };

    // areas already on the page are drawn as soon as this file loads, so they get the new texts too
    static SetStrings(strings) {
        Object.assign(ImageDragArea.strings, strings);
        for (const area of document.querySelectorAll("image-drag-area")) {
            area.drawTexts();
        }
    }

    files = [];
    built = false;
    processing = false;
    previewUrls = [];
    fileInput = null;
    el_dragged = null;
    el_preview = null;
    el_info = null;
    el_remove = null;
    el_instructions = null;
    // only when the ui is generated
    el_center = null;
    el_hover = null;

    constructor() {
        super();
        this.pasteHandler = this.pasteHandler.bind(this);
    }

    connectedCallback() {
        if (!this.built) {
            this.built = true;
            this.build();

            const prefill = this.getAttribute("prefill");
            if (prefill) {
                this.files = [prefill];
            }
        }
        this.updatePreview();
        document.addEventListener("paste", this.pasteHandler);
    }

    disconnectedCallback() {
        document.removeEventListener("paste", this.pasteHandler);
        this.clearPreview();
    }

    // image, video, audio, or an extension like .zip
    getAllowedContent() {
        const allowed = this.getAttribute("allowed-content") || "image";
        return allowed.split(",").map((type) => type.trim().toLowerCase());
    }

    getMaxFiles(type) {
        const max = this.getAttribute(`max-${type}s`) ?? this.getAttribute("max") ?? 1;
        return parseInt(max);
    }

    // in MB, null is no limit
    getMaxSize(type) {
        const size = this.getAttribute(`max-size-${type}s`) ?? this.getAttribute("max-size");
        if (size === null) {
            return null;
        }
        return parseFloat(size);
    }

    isGif(file) {
        return file.type === "image/gif" || (file.name || "").toLowerCase().endsWith(".gif");
    }

    // which of the allowed types it is, null when it's none of them
    getAllowedType(file) {
        const name = (file.name || "").toLowerCase();
        for (const type of this.getAllowedContent()) {
            if (type.startsWith(".") && name.endsWith(type)) return type;
            if (type === this.getFileType(file)) return type;
        }
        return null;
    }

    // files is urls too, from prefill
    getFileType(file) {
        let name = file;
        if (file instanceof Blob) {
            const type = file.type.split("/")[0];
            if (DEFAULT_ICONS[type]) return type;
            name = file.name || "";
        }

        // some systems give no mime type for mkv/avi/etc, so fall back to the extension
        const extension = name.split("?")[0].split(".").pop().toLowerCase();
        if (VIDEO_EXTENSIONS.includes(extension)) return "video";
        if (file instanceof Blob) return "";
        return "image";
    }

    build() {
        // a site's own ui, hidden while there's a preview
        this.el_instructions = this.querySelector(".center");

        D2._appendChildren(this, () => {
            this.fileInput = D2.CustomPlus("input", "file-input", { type: "file" });

            this.el_dragged = D2.Div("file-dragged hidden", () => {
                this.el_preview = D2.Div("preview-container");
                if (this.hasAttribute("show-info")) {
                    this.el_info = D2.Div("file-info");
                }
                // with drag-when-set you pick another file instead
                if (!this.hasAttribute("drag-when-set")) {
                    this.el_remove = D2.Button("", "remove");
                    this.el_remove.type = "button";
                }
            });

            if (this.getAttribute("generate_ui") !== "false") {
                this.el_center = D2.Div("center");
                this.el_hover = D2.Div("hover-overlay");
                this.el_instructions = this.el_center;
            }
        });
        this.drawTexts();

        this.addEventListener("dragenter", (e) => this.dragEnter(e));
        this.addEventListener("dragleave", (e) => this.dragLeave(e));
        this.addEventListener("dragover", (e) => e.preventDefault());
        this.addEventListener("drop", (e) => this.dropHandler(e));
        this.addEventListener("click", () => {
            if (this.files.length === 0 || this.hasAttribute("drag-when-set")) this.openPicker();
        });

        // the input's own events would look like they came from the area
        this.fileInput.addEventListener("click", (e) => e.stopPropagation());
        this.fileInput.addEventListener("change", (e) => {
            e.stopPropagation();
            this.fileInputHandler();
        });

        if (this.el_remove !== null) {
            this.el_remove.addEventListener("click", (e) => {
                e.stopPropagation();
                this.resetFiles();
            });
        }
    }

    drawTexts() {
        if (!this.built) return;
        const strings = ImageDragArea.strings;

        if (this.el_remove !== null) {
            this.el_remove.innerText = strings.remove;
        }
        if (this.el_center === null) return;

        this.el_hover.replaceChildren();
        D2._appendChildren(this.el_hover, () => {
            D2.Text("h1", strings.drop);
        });

        const allowed = this.getAllowedContent();
        const types = allowed.map((type) => strings[type] ?? type);

        this.el_center.replaceChildren();
        D2._appendChildren(this.el_center, () => {
            D2.Div("icons", () => {
                for (const type of allowed) {
                    D2.TirianIcon(DEFAULT_ICONS[type] ?? "upload");
                }
            });
            D2.Div("texts", () => {
                D2.Text("h1", Fill(strings.drag, { types: types.join(", ") }));
                D2.Text("h2", strings.click);
                this.drawMaxSizes(allowed);
            });
        });
    }

    drawMaxSizes(allowed) {
        const strings = ImageDragArea.strings;
        const limited = allowed.filter((type) => this.getMaxSize(type) !== null);
        if (limited.length === 0) return;

        D2.Custom("h3", "", () => {
            if (allowed.length === 1) {
                D2.Text("span", strings.max_size + " ");
                D2.Text("strong", this.getMaxSize(allowed[0]) + "MB");
                return;
            }

            D2.Text("span", strings.max_sizes + ": ");
            limited.forEach((type, index) => {
                if (index > 0) D2.Text("span", " | ");
                D2.Text("span", (strings[type] ?? type) + " ");
                D2.Text("strong", this.getMaxSize(type) + "MB");
            });
        });
    }

    openPicker() {
        const allowed = this.getAllowedContent();
        const accept = allowed.map((type) => {
            if (type.startsWith(".")) return type;
            return type + "/*";
        });
        this.fileInput.accept = accept.join(",");
        this.fileInput.multiple = allowed.length > 1 || this.getMaxFiles(allowed[0]) > 1;
        this.fileInput.click();
    }

    // the file to use, null when it was cancelled
    async cropFile(file) {
        if (!this.hasAttribute("crop") || this.getAttribute("crop") === "false") return file;
        if (this.getFileType(file) !== "image") return file;

        const options = { shape: this.getAttribute("cropMode") ?? "rectangle" };
        if (this.hasAttribute("cropAspectRatio")) {
            options.ratio = ParseRatio(this.getAttribute("cropAspectRatio"));
        }

        try {
            return await CropImage(file, options);
        } catch (e) {
            console.error(e);
            PushToast({ theme: "error", content: ImageDragArea.strings.crop_failed });
            return file;
        }
    }

    // the ones that are allowed, on top of the files in existing
    async processFiles(files, existing) {
        const strings = ImageDragArea.strings;
        const errors = [];
        const result = [];

        for (const file of files) {
            const type = this.getAllowedType(file);
            if (type === null) {
                errors.push(Fill(strings.unsupported, { name: file.name }));
                continue;
            }

            const count = [...existing, ...result].filter((other) => this.getAllowedType(other) === type).length;
            if (count >= this.getMaxFiles(type)) continue;

            // gifs count as images here, but some servers treat them as video
            let sizeType = type;
            if (this.isGif(file) && this.hasAttribute("max-size-gifs")) sizeType = "gif";

            const maxSize = this.getMaxSize(sizeType);
            if (maxSize !== null && file.size > maxSize * 1024 * 1024) {
                errors.push(Fill(strings.too_large, { name: file.name, size: maxSize }));
                continue;
            }

            const cropped = await this.cropFile(file);
            if (cropped === null) continue;
            result.push(cropped);
        }

        if (errors.length > 0) {
            PushToast({ theme: "error", content: errors.join("\n") });
        }
        return result;
    }

    async addFiles(files) {
        // pasting again while the crop popup is open
        if (this.processing) return;
        this.processing = true;

        let existing = [];
        if (this.hasAttribute("add-more")) {
            existing = this.files;
        }

        let processed;
        try {
            processed = await this.processFiles(files, existing);
        } finally {
            this.processing = false;
        }
        // nothing usable, keep what was there
        if (processed.length === 0) return;

        this.files = [...existing, ...processed];
        this.updatePreview();
        this.dispatchEvent(new CustomEvent("filedropped", { detail: { files: this.files } }));
        this.dispatchEvent(new Event("change"));
    }

    resetFiles() {
        this.files = [];
        this.updatePreview();
        this.dispatchEvent(new Event("change"));
    }

    dragEnter(e) {
        e.preventDefault();
        this.classList.add("hover-overlay-active");
    }

    dragLeave(e) {
        // still inside, just onto something else in here
        if (e.relatedTarget !== null && this.contains(e.relatedTarget)) return;
        this.classList.remove("hover-overlay-active");
    }

    dropHandler(e) {
        e.preventDefault();
        this.classList.remove("hover-overlay-active");
        this.addFiles([...e.dataTransfer.files]);
    }

    fileInputHandler() {
        const files = [...this.fileInput.files];
        // so picking the same file again still fires change
        this.fileInput.value = "";
        this.addFiles(files);
    }

    pasteHandler(e) {
        if (!this.hasAttribute("allow-paste")) return;
        if (!this.getAllowedContent().includes("image")) return;

        for (const item of e.clipboardData.items) {
            if (!item.type.startsWith("image/")) continue;
            const file = item.getAsFile();
            if (file !== null) {
                this.addFiles([file]);
                return;
            }
        }
    }

    getPreview(file) {
        let url = file;
        if (file instanceof Blob) {
            url = URL.createObjectURL(file);
            this.previewUrls.push(url);
        }

        switch (this.getFileType(file)) {
            case "image": return D2.Image("", url);
            case "video": return D2.CustomPlus("video", "", { src: url, controls: "" });
            case "audio": return D2.CustomPlus("audio", "", { src: url, controls: "" });
        }
        return D2.Text("p", file.name);
    }

    clearPreview() {
        this.el_preview.replaceChildren();
        for (const url of this.previewUrls) {
            URL.revokeObjectURL(url);
        }
        this.previewUrls = [];
    }

    updatePreview() {
        this.clearPreview();

        const show = this.files.length > 0 && this.getAttribute("preview") !== "false";
        this.el_dragged.classList.toggle("hidden", !show);
        if (this.el_instructions !== null) {
            this.el_instructions.classList.toggle("hidden", show);
        }
        if (!show) return;

        D2._appendChildren(this.el_preview, () => {
            for (const file of this.files) {
                this.getPreview(file);
            }
        });
        if (this.el_info !== null) this.updateInfo();
    }

    formatSize(bytes) {
        if (bytes >= 1024 * 1024) return (bytes / 1024 / 1024).toFixed(1) + " MB";
        return Math.max(1, Math.round(bytes / 1024)) + " KB";
    }

    updateInfo() {
        this.el_info.replaceChildren();
        D2._appendChildren(this.el_info, () => {
            this.files.forEach((file, index) => {
                if (!(file instanceof Blob)) return;

                let details;
                D2.Div("file-info-line", () => {
                    D2.Text("strong", file.name || ImageDragArea.strings.pasted_image);
                    details = D2.Text("span", this.formatSize(file.size));
                });

                const setDimensions = (width, height) => {
                    if (!width || !height) return;
                    details.innerText = `${this.formatSize(file.size)} · ${width} × ${height}`;
                };

                const preview = this.el_preview.children[index];
                if (preview instanceof HTMLImageElement) {
                    preview.addEventListener("load", () => setDimensions(preview.naturalWidth, preview.naturalHeight));
                }
                if (preview instanceof HTMLVideoElement) {
                    preview.addEventListener("loadedmetadata", () => setDimensions(preview.videoWidth, preview.videoHeight));
                }
            });
        });
    }
}

if (!customElements.get("image-drag-area")) {
    customElements.define("image-drag-area", ImageDragArea);
}
