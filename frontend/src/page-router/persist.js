function Move(element, target) {
    // keeps islands and iframes in it running, not every browser has it yet
    if (target.parentNode.moveBefore !== undefined) {
        target.parentNode.moveBefore(element, target);
        target.remove();
        return;
    }
    target.replaceWith(element);
}

// moves [page-persist] elements both pages have into the new one, scroll, typed text and all
// the old page keeps a copy for as long as it's still on screen
export function Persist(oldPage, page) {
    const persisted = [];
    for (const fresh of page.querySelectorAll("[page-persist]")) {
        const name = CSS.escape(fresh.getAttribute("page-persist"));
        const live = oldPage.querySelector(`[page-persist="${name}"]`);
        if (live === null) continue;

        // moving an element loses its scroll position
        const scroll = live.scrollTop;
        const copy = live.cloneNode(true);
        // it already has what the island drew, starting it again would only empty it
        for (const island of copy.querySelectorAll("[island]")) {
            island.setAttribute("island-copy", "");
        }
        live.before(copy);
        copy.scrollTop = scroll;
        Move(live, fresh);
        live.scrollTop = scroll;

        persisted.push({ live, copy, scroll });
    }
    return persisted;
}

// back to the page that's still showing
export function Unpersist(persisted) {
    for (const entry of persisted) {
        Move(entry.live, entry.copy);
        entry.live.scrollTop = entry.scroll;
    }
}

function Decode(path) {
    try {
        return decodeURIComponent(path);
    } catch (e) {
        return path;
    }
}

// the server doesn't redraw what stays around the page, so links in [page-links] to the current one
// get their class here, "active" or whatever it's set to. scrolled into view if it's out of it
export function MarkLinks(root) {
    const current = Decode(location.pathname);

    for (const element of root.querySelectorAll("[page-links]")) {
        const className = element.getAttribute("page-links") || "active";
        let active = null;
        for (const link of element.querySelectorAll("a[href]")) {
            const isCurrent = link.origin === location.origin && Decode(link.pathname) === current;
            link.classList.toggle(className, isCurrent);
            if (isCurrent) {
                active = link;
            }
        }
        if (active === null) continue;

        const linkRect = active.getBoundingClientRect();
        const rect = element.getBoundingClientRect();
        if (linkRect.top < rect.top) {
            element.scrollTop -= rect.top - linkRect.top + 8;
        } else if (linkRect.bottom > rect.bottom) {
            element.scrollTop += linkRect.bottom - rect.bottom + 8;
        }
    }
}
