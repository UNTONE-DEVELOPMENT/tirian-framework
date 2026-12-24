import LazyLoad from "vanilla-lazyload";
import { ImagesOnScreen } from "../utils/on-screen.js";
import { OnPageChange } from "./observer.js";

// every img.lazy with a data-src, D2.LazyImage makes these, including ones added later
export function InitLazyLoad() {
    const loader = new LazyLoad({
        elements_selector: ".lazy",
        callback_error: (element) => {
            element.src = element.getAttribute("data-src");
        },
    });

    // the page router's next page is still hidden here, what's on screen should be there when it shows
    window.addEventListener("tirian:page-ready", (e) => {
        loader.loadAll(ImagesOnScreen(e.detail.page, ".lazy"));
        loader.update();
    });

    OnPageChange(() => {
        loader.update();
    });
}
