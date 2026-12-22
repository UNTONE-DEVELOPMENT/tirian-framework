import { D2 } from "../d2.js";
import { OnPageChange } from "./observer.js";

// photoswipe and all the lightbox css are only downloaded the first time one opens
let PhotoSwipe = null;
let loading = null;

async function Load() {
    if (loading === null) {
        loading = Promise.all([
            import("photoswipe"),
            import("photoswipe/style.css"),
            import("../css/lightbox.css"),
        ]).then((modules) => {
            PhotoSwipe = modules[0].default;
        });
    }
    await loading;
}

function IconHTML(name) {
    return D2.TirianIcon(name).outerHTML;
}

// photoswipe calls these svgs, but any html works
function IconOptions() {
    return {
        closeSVG: IconHTML("close"),
        // the css shows one of the two
        zoomSVG: IconHTML("zoom-in") + IconHTML("zoom-out"),
        arrowPrevSVG: IconHTML("previous"),
        arrowNextSVG: IconHTML("next"),
        preloaderSVG: IconHTML("loading"),
    };
}

function AddCaption(pswp) {
    pswp.on("uiRegister", () => {
        pswp.ui.registerElement({
            name: "caption",
            className: "lightbox-caption",
            appendTo: "root",
            onInit: (element) => {
                pswp.on("change", () => {
                    element.replaceChildren(pswp.currSlide.data.caption);
                });
            },
        });
    });
}

// photoswipe wants every size up front, images without one get theirs once they've loaded
function AddMissingSizes(pswp) {
    pswp.on("loadComplete", (e) => {
        const item = e.content.data;
        const image = e.content.element;
        if (e.isError || (item.width && item.height)) {
            return;
        }
        // some svgs have no size at all, those just fill the screen
        if (!image.naturalWidth || !image.naturalHeight) {
            return;
        }

        item.width = image.naturalWidth;
        item.height = image.naturalHeight;

        // cached images get here while photoswipe is still adding the slide
        setTimeout(() => {
            RefreshSlide(pswp, e.content.index);
        });
    });
}

function RefreshSlide(pswp, index) {
    if (pswp.isDestroying) {
        return;
    }
    if (pswp.opener.isOpen) {
        pswp.refreshSlideContent(index);
        return;
    }
    pswp.on("openingAnimationEnd", () => {
        pswp.refreshSlideContent(index);
    });
}

export class Lightbox {
    static #defaults = {
        loop: false,
        wheelToZoom: true,
        showHideAnimationType: "fade",
        bgOpacity: 0.9,
    };

    // items: [{ src, thumb, alt, caption, width, height }], only src is needed
    // caption is shown as text, or it can be an element
    // overrides are photoswipe options, returns the photoswipe instance
    static async open(items, startIndex = 0, overrides = {}) {
        if (items.length === 0) {
            return null;
        }
        await Load();

        // clicked twice while it was downloading
        if (document.querySelector(".pswp") !== null) {
            return null;
        }

        const pswp = new PhotoSwipe({
            ...Lightbox.#defaults,
            ...IconOptions(),
            ...overrides,
            index: startIndex,
            dataSource: items.map((item) => ({
                src: item.src,
                msrc: item.thumb || item.src,
                alt: item.alt || "",
                caption: item.caption || "",
                width: item.width,
                height: item.height,
            })),
        });

        // it only shows the first image's thumbnail by default
        pswp.addFilter("placeholderSrc", (src, content) => content.data.msrc);

        AddCaption(pswp);
        AddMissingSizes(pswp);
        pswp.init();
        return pswp;
    }
}

function OpenImage(img) {
    const item = {
        src: img.src,
        thumb: img.src,
        alt: img.alt,
        caption: img.dataset.lightboxCaption,
        width: img.naturalWidth,
        height: img.naturalHeight,
    };

    // the full size one, its size isn't known yet
    if (img.dataset.lightboxSrc) {
        item.src = img.dataset.lightboxSrc;
        item.width = null;
        item.height = null;
    }

    Lightbox.open([item]);
}

// every <img class="lightbox"> opens on click, including ones added later
export function InitLightbox() {
    OnPageChange(() => {
        for (const img of document.querySelectorAll("img.lightbox:not([data-lightbox-bound])")) {
            img.dataset.lightboxBound = "1";
            img.style.cursor = "zoom-in";
            img.addEventListener("click", () => {
                OpenImage(img);
            });
        }
    });
}
