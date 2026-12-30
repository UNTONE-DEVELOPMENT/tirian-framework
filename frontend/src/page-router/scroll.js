// how long going back keeps putting the scroll back while content (galleries) loads in
const KEEP_SCROLL_TIME = 3000;
const USER_SCROLLS = ["wheel", "touchstart", "keydown", "pointerdown"];

function Sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

// what scrolls the page: the page itself, something around it, or the whole document
function PageScroller(page) {
    let element = page;
    while (element !== null && element !== document.body && element !== document.documentElement) {
        const style = getComputedStyle(element);
        // overflow-x alone makes this auto too, so it has to really have something to scroll
        if (/(auto|scroll)/.test(style.overflowY) && element.scrollHeight > element.clientHeight) {
            return element;
        }
        element = element.parentElement;
    }
    return document.scrollingElement;
}

// parts of the page that scroll by themselves
function InnerScrollers(page) {
    return Array.from(page.querySelectorAll("[page-scroll]"));
}

// false when it's too short to scroll that far yet
function ScrollTo(element, top) {
    if (Math.abs(element.scrollTop - top) > 1) {
        // instant, so scroll-behavior: smooth doesn't animate it
        element.scrollTo({ top: top, behavior: "instant" });
    }
    return Math.abs(element.scrollTop - top) <= 1;
}

// the page first, then every [page-scroll] in it
export function ReadScroll(page) {
    const positions = [PageScroller(page).scrollTop];
    for (const element of InnerScrollers(page)) {
        positions.push(element.scrollTop);
    }
    return positions;
}

// true once everything is where it should be
function ApplyScroll(scrollers, positions) {
    let done = true;
    for (let i = 0; i < scrollers.length; i++) {
        if (positions[i] === undefined) continue;
        if (!ScrollTo(scrollers[i], positions[i])) {
            done = false;
        }
    }
    return done;
}

function HashTarget(page, hash) {
    if (hash.length < 2) {
        return null;
    }
    let id = hash.slice(1);
    try {
        id = decodeURIComponent(id);
    } catch (e) {
        // not encoded properly, might still be an id
    }
    return page.querySelector("#" + CSS.escape(id));
}

// positions null is a page that's opened for the first time
export function ShowScroll(page, positions, hash) {
    const target = HashTarget(page, hash);
    if (positions === null && target !== null) {
        target.scrollIntoView({ behavior: "instant" });
        return;
    }
    ApplyScroll([PageScroller(page), ...InnerScrollers(page)], positions ?? [0]);
}

// lays the new page out behind the old one, exactly as wide and never higher than a screen
// so it can't make the document longer. returns how much of the document is above it
export function Stage(page, oldPage) {
    const scroller = PageScroller(oldPage);
    const rect = oldPage.getBoundingClientRect();
    let above = 0;
    if (scroller !== oldPage) {
        above = rect.top + scroller.scrollTop;
        if (scroller !== document.scrollingElement) {
            above -= scroller.getBoundingClientRect().top;
        }
    }

    page.classList.add("page-staging");
    page.style.setProperty("--page-staging-width", rect.width + "px");
    page.style.setProperty("--page-staging-height", Math.min(rect.height, window.innerHeight) + "px");
    return above;
}

export function Unstage(page) {
    page.classList.remove("page-staging");
    page.style.removeProperty("--page-staging-width");
    page.style.removeProperty("--page-staging-height");
}

// scrolls the hidden page to where it's going to be, so what's on screen can load first
export function StageScroll(page, positions, hash, above) {
    const target = HashTarget(page, hash);
    if (positions === null) {
        if (target !== null) {
            page.scrollTop += target.getBoundingClientRect().top - page.getBoundingClientRect().top;
        }
        return true;
    }
    const staged = [Math.max(positions[0] - above, 0), ...positions.slice(1)];
    return ApplyScroll([page, ...InnerScrollers(page)], staged);
}

// the page is too short to scroll back down until its galleries are in
export async function WaitForScroll(page, positions, above, signal) {
    const start = performance.now();
    while (!StageScroll(page, positions, "", above)) {
        if (signal.aborted) return;
        if (performance.now() - start > KEEP_SCROLL_TIME) return;
        await Sleep(100);
    }
}

// in case something still comes in after the page is up
// keeps putting the position back until it fits, time's up or the user scrolls
export async function KeepScroll(page, positions, isCurrent) {
    const start = performance.now();
    const stopping = new AbortController();
    for (const type of USER_SCROLLS) {
        window.addEventListener(type, () => stopping.abort(), { capture: true, signal: stopping.signal });
    }

    while (!stopping.signal.aborted && isCurrent()) {
        // asked again every time, a page that was too short may not have been the one scrolling
        if (ApplyScroll([PageScroller(page), ...InnerScrollers(page)], positions)) break;
        if (performance.now() - start > KEEP_SCROLL_TIME) break;
        await Sleep(100);
    }
    stopping.abort();
}
