// slides bars off the screen while scrolling down and back in while scrolling up, like most apps do
// they move along with the scroll itself instead of playing an animation, and finish on their own when it stops halfway

const USER_SCROLLS = ["wheel", "touchstart", "keydown", "pointerdown"];

const SETTLE_AFTER = 100; // ms without scrolling before a half hidden bar finishes
const SETTLE_TIME = 150; // ms it takes to do that
const KEYBOARD_HEIGHT = 150; // px, anything smaller is the browser's own bars

let options = null;
let media = null;

let scroller = null;
let lastTop = 0;
let userScrolled = false; // going back to a page scrolls it too, that shouldn't hide anything
let touching = false;
let kept = false;

let bars = []; // { element, distance, direction }
let distance = 0; // px of scrolling until everything's gone
let offset = 0; // how far along that is

let settleTimeout = null;
let settleFrame = null;

// the element that scrolled, null when it's not one of ours
function FindScroller(target) {
    if (target === document) {
        if (options.scroller) return null;
        return document.scrollingElement;
    }
    if (!options.scroller || !target.matches(options.scroller)) return null;
    // the next page, still loading behind this one
    if (target.closest(".page-staging")) return null;
    return target;
}

function FindVisible(selector) {
    if (!selector) return [];
    return Array.from(document.querySelectorAll(selector)).filter((el) => {
        return el.getClientRects().length > 0 && !el.closest(".page-staging");
    });
}

function KeyboardOpen() {
    if (!window.visualViewport) return false;
    // times the scale, zooming in makes it smaller too
    const height = window.visualViewport.height * window.visualViewport.scale;
    return window.innerHeight - height > KEYBOARD_HEIGHT;
}

// only while they're all in view, moving them changes what this reads
function Measure() {
    let top = 0;
    let bottom = window.innerHeight;
    if (scroller !== document.scrollingElement) {
        const rect = scroller.getBoundingClientRect();
        top = rect.top;
        bottom = rect.bottom;
    }

    bars = [];
    distance = 0;
    for (const element of FindVisible(options.top)) {
        const height = element.getBoundingClientRect().bottom - top;
        bars.push({ element: element, distance: height, direction: -1 });
        distance = Math.max(distance, height);
    }
    // these are done at the same time as the top ones, whatever their size
    for (const element of FindVisible(options.bottom)) {
        const height = bottom - element.getBoundingClientRect().top;
        // next to the page instead of on top of it, moving it would only leave a gap
        if (height <= 0) continue;
        bars.push({ element: element, distance: height, direction: 1 });
    }
    if (distance === 0) {
        for (const bar of bars) {
            distance = Math.max(distance, bar.distance);
        }
    }
}

function Move(value) {
    offset = value;
    for (const bar of bars) {
        if (offset === 0) {
            bar.element.style.translate = "";
            continue;
        }
        let moved = offset;
        if (bar.direction === 1) {
            moved = bar.distance * (offset / distance);
        }
        bar.element.style.translate = `0px ${moved * bar.direction}px`;
    }
}

function StopSettling() {
    clearTimeout(settleTimeout);
    cancelAnimationFrame(settleFrame);
}

function SettleTo(target) {
    StopSettling();
    if (offset === target) return;

    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
        Move(target);
        return;
    }

    const from = offset;
    const start = performance.now();
    const step = (now) => {
        const progress = Math.min(Math.max((now - start) / SETTLE_TIME, 0), 1);
        const eased = 1 - (1 - progress) * (1 - progress);
        Move(from + (target - from) * eased);
        if (progress < 1) {
            settleFrame = requestAnimationFrame(step);
        }
    };
    settleFrame = requestAnimationFrame(step);
}

function QueueSettle() {
    clearTimeout(settleTimeout);
    settleTimeout = setTimeout(() => {
        // a finger holding still isn't done yet
        if (touching) return;
        // hiding them all the way this close to the top would show the empty space they sit in
        if (offset > distance / 2 && lastTop >= distance) {
            SettleTo(distance);
        } else {
            SettleTo(0);
        }
    }, SETTLE_AFTER);
}

function Reset() {
    StopSettling();
    Move(0);
    scroller = null;
    userScrolled = false;
}

function OnScroll(e) {
    if (!media.matches) return;
    const element = FindScroller(e.target);
    if (element === null) return;

    // ios scrolls past both ends and bounces back
    const max = element.scrollHeight - element.clientHeight;
    const top = Math.max(Math.min(element.scrollTop, max), 0);
    if (element !== scroller) {
        scroller = element;
        lastTop = top;
        return;
    }
    const moved = top - lastTop;
    lastTop = top;

    if (!userScrolled || kept || KeyboardOpen()) return;
    if (offset === 0) {
        if (moved <= 0) return;
        Measure();
    }

    StopSettling();
    Move(Math.max(Math.min(offset + moved, distance, top), 0));
    QueueSettle();
}

function OnUserScroll() {
    if (!media.matches) return;
    userScrolled = true;
    kept = FindVisible(options.keep).length > 0;
    if (kept) {
        SettleTo(0);
    }
}

function OnTouchStart() {
    touching = true;
    StopSettling();
}

function OnTouchEnd(e) {
    if (e.touches.length > 0) return;
    touching = false;
    if (offset > 0) {
        QueueSettle();
    }
}

let initialised = false;

export function InitHideBars(hideBars) {
    if (initialised) return;
    initialised = true;

    options = hideBars;
    media = window.matchMedia(options.media ?? "all");
    media.addEventListener("change", Reset);

    // capture, scrolling inside an element doesn't bubble
    document.addEventListener("scroll", OnScroll, { capture: true, passive: true });
    document.addEventListener("touchstart", OnTouchStart, { capture: true, passive: true });
    document.addEventListener("touchend", OnTouchEnd, { capture: true, passive: true });
    document.addEventListener("touchcancel", OnTouchEnd, { capture: true, passive: true });
    for (const type of USER_SCROLLS) {
        document.addEventListener(type, OnUserScroll, { capture: true, passive: true });
    }

    // tabbing to something in a hidden bar
    document.addEventListener("focusin", (e) => {
        if (offset > 0 && bars.some((bar) => bar.element.contains(e.target))) {
            SettleTo(0);
        }
    });
    if (window.visualViewport) {
        window.visualViewport.addEventListener("resize", () => {
            if (KeyboardOpen()) {
                SettleTo(0);
            }
        });
    }

    // turning the phone. only the width, the browser's own bars change the height while scrolling
    let width = window.innerWidth;
    window.addEventListener("resize", () => {
        if (window.innerWidth === width) return;
        width = window.innerWidth;
        Reset();
    });

    window.addEventListener("tirian:page-change", Reset);
}
