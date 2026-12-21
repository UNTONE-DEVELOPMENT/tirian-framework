import LazyLoad from "vanilla-lazyload";

// every img.lazy with a data-src, D2.LazyImage makes these. call update() after adding more
export function createLazyLoadInstance() {
    return new LazyLoad({
        elements_selector: ".lazy",
        callback_error: (element) => {
            element.src = element.getAttribute("data-src");
        },
    });
}
