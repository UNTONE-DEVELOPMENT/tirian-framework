import { insertParam, getParam, removeParam, isSamePage } from "../utils/url-query.js";
import { OnPageChange } from "./observer.js";

const initializedContainers = new WeakSet();

const mobileQuery = window.matchMedia("(max-width: 800px)");
const reducedMotionQuery = window.matchMedia("(prefers-reduced-motion: reduce)");

// containers with a mobile-sidebar tab, for when the screen goes over the breakpoint
const mobileSidebarContainers = [];

// the container a tab or button belongs to, so nested containers don't steal each other's
// buttons can point at an outer container with otab-button-container="name"
function Owner(el) {
    if (el.hasAttribute("otab-button-container")) {
        const name = el.getAttribute("otab-button-container");
        return el.closest(`[otab-container="${name}"]`);
    }
    // from the parent, a tab can be a container itself
    return el.parentElement.closest("[otab-container]");
}

export { Owner as otabOwner };

// containers living inside a tab, including the tab itself when it is a container too
function NestedContainers(tab) {
    const nested = Array.from(tab.querySelectorAll("[otab-container]"));
    if (tab.hasAttribute("otab-container")) {
        nested.unshift(tab);
    }
    return nested;
}

// a nested container only keeps its url param while the tab holding it is showing
// restore is false when the url is already right (load, back/forward)
function SyncNestedParams(tab, showing, restore) {
    for (const nested of NestedContainers(tab)) {
        if (nested.hasAttribute("otab-no-history")) {
            continue;
        }

        const key = nested.getAttribute("otab-container");
        if (!showing) {
            removeParam(key, false);
            continue;
        }
        const current = nested.currentTab;
        if (restore && current && current !== nested.getAttribute("otab-default")) {
            insertParam(key, current, false);
        }
    }
}

function ScrollParent(el) {
    while (el && el !== document.body) {
        const style = getComputedStyle(el);
        if (/(auto|scroll)/.test(style.overflowY) && el.scrollHeight > el.clientHeight) {
            return el;
        }
        el = el.parentElement;
    }
    return document.scrollingElement || document.documentElement;
}

// what an absolutely positioned child would actually sit in. not the same as offsetParent,
// that one skips static elements with a transform, filter or contain
function ContainingBlock(el) {
    let node = el.parentElement;
    while (node) {
        const style = getComputedStyle(node);
        if (style.position !== "static") return node;
        if (style.transform !== "none" || style.perspective !== "none") return node;
        if (style.filter !== "none" || style.backdropFilter !== "none") return node;
        if (/transform|filter|perspective/.test(style.willChange)) return node;
        if (/paint|layout|strict|content/.test(style.contain)) return node;
        node = node.parentElement;
    }
    return null;
}

// pins a tab where it is now, so it can fade out while the next one takes its place
function FadeOut(tab, duration) {
    ClearFadeOut(tab);
    if (tab.offsetParent === null && tab.offsetHeight === 0) {
        return false;
    }

    const rect = tab.getBoundingClientRect();
    const block = ContainingBlock(tab);
    let top = rect.top + window.scrollY;
    let left = rect.left + window.scrollX;

    if (block !== null) {
        // top/left count from inside the border, and scroll along with the content
        const blockRect = block.getBoundingClientRect();
        top = rect.top - blockRect.top - block.clientTop + block.scrollTop;
        left = rect.left - blockRect.left - block.clientLeft + block.scrollLeft;
    }

    tab.style.setProperty("--top", top + "px");
    tab.style.setProperty("--left", left + "px");
    tab.style.setProperty("--width", tab.offsetWidth + "px");
    tab.style.setProperty("--height", tab.offsetHeight + "px");
    tab.classList.add("otab-animate-away");

    tab._otabTimer = setTimeout(() => {
        tab.classList.add("otab-hidden");
        ClearFadeOut(tab);
    }, duration);
    return true;
}

function ClearFadeOut(tab) {
    clearTimeout(tab._otabTimer);
    tab.classList.remove("otab-animate-away");
    tab.style.removeProperty("--top");
    tab.style.removeProperty("--left");
    tab.style.removeProperty("--width");
    tab.style.removeProperty("--height");
}

// the class is taken off afterwards so the next switch can restart it
function FadeIn(tab, container, duration) {
    clearTimeout(tab._otabInTimer);
    tab.classList.remove("otab-animate-in");
    container.style.setProperty("--new-panel-height", tab.offsetHeight + "px");
    tab.classList.add("otab-animate-in");
    tab._otabInTimer = setTimeout(() => {
        tab.classList.remove("otab-animate-in");
    }, duration);
}

function SendPageOpen(el, tabName) {
    const event = new Event("page-open");
    event.tab = tabName;
    el.dispatchEvent(event);
}

// locks the container to its tallest tab, so switching doesn't move what's below it
function LockHeight(container, tabs) {
    let height = 0;
    let tallest = null;
    for (const tab of tabs) {
        const tabHeight = tab.getBoundingClientRect().height;
        if (tabHeight > height) {
            height = tabHeight;
            tallest = tab;
        }
    }

    for (const tab of tabs) {
        tab.classList.toggle("otab-hidden", tab !== tallest);
    }
    container.style.height = container.getBoundingClientRect().height + "px";
}

function LoadContainer(container) {
    const name = container.getAttribute("otab-container");
    const useHistory = !container.hasAttribute("otab-no-history");
    // for small ones inside a page
    const canScroll = !container.hasAttribute("otab-no-scroll");

    const tabs = Array.from(container.querySelectorAll("[otab-name]"))
        .filter(tab => Owner(tab) === container);
    const buttons = Array.from(container.querySelectorAll("[otab-button]"))
        .filter(button => Owner(button) === container);

    const delay = parseInt(container.getAttribute("otab-delay")) || 0;

    // otab-animate turns on fading, its value is the time in ms
    const animate = container.hasAttribute("otab-animate") && !reducedMotionQuery.matches;
    const duration = parseInt(container.getAttribute("otab-animate")) || 200;
    if (animate) {
        container.style.setProperty("--otab-duration", duration + "ms");
    }

    if (container.hasAttribute("otab-height-max")) {
        LockHeight(container, tabs);
    }

    // always there on desktop, a tab of its own on mobile
    const sidebar = tabs.find(tab => tab.getAttribute("otab-special") === "mobile-sidebar") || null;

    let lastTab = "";
    let pushHistory = false;

    function ShowTab(tab, fade) {
        tab.classList.remove("otab-hidden");
        if (fade) {
            FadeIn(tab, container, duration);
        }
    }

    function SwitchTab(tabName, push = true, scroll = push) {
        const isMobile = mobileQuery.matches;

        // the sidebar can't be the open tab on desktop, it's always shown there
        if (!isMobile && sidebar !== null && tabName === sidebar.getAttribute("otab-name")) {
            const fallback = container.getAttribute("otab-default");
            if (fallback) {
                tabName = fallback;
            }
        }

        const changed = lastTab !== tabName;

        // before anything else moves, showing the new tab first could shift the old one
        let fadingOut = null;
        if (animate && lastTab && changed) {
            const outgoing = tabs.find(tab => tab.getAttribute("otab-name") === lastTab);
            const stays = outgoing === sidebar && !isMobile;
            if (outgoing && !stays && !outgoing.classList.contains("otab-hidden")) {
                // going back to an earlier tab slides the other way
                let direction = 1;
                if (tabs.findIndex(tab => tab.getAttribute("otab-name") === tabName) < tabs.indexOf(outgoing)) {
                    direction = -1;
                }
                container.style.setProperty("--otab-direction", direction);
                container.style.setProperty("--previous-panel-height", outgoing.offsetHeight + "px");

                if (FadeOut(outgoing, duration)) {
                    fadingOut = outgoing;
                }
            }
        }

        for (const tab of tabs) {
            const isTarget = tab.getAttribute("otab-name") === tabName;
            const alwaysShown = tab === sidebar && !isMobile;

            tab.classList.toggle("otab-predelay-activated", isTarget);
            tab.setAttribute("aria-hidden", String(!isTarget && !alwaysShown));

            if (alwaysShown) {
                ClearFadeOut(tab);
                tab.classList.remove("otab-hidden");
            } else if (isTarget) {
                // might still be fading out if they went straight back to it
                ClearFadeOut(tab);
                if (delay !== 0) {
                    setTimeout(() => {
                        // already on another tab by now
                        if (lastTab !== tabName) {
                            return;
                        }
                        ShowTab(tab, animate && changed);
                    }, delay);
                } else {
                    // avoids slight visual flash when changing tabs :)
                    ShowTab(tab, animate && changed);
                }
            } else if (tab !== fadingOut) {
                ClearFadeOut(tab);
                tab.classList.add("otab-hidden");
            }
        }

        for (const button of buttons) {
            button.classList.toggle("otab-button-active", button.getAttribute("otab-button") === tabName);
        }

        if (useHistory) {
            if (container.getAttribute("otab-default") === tabName) {
                removeParam(name, push && pushHistory);
            } else if (changed && push) {
                insertParam(name, tabName, pushHistory);
            }
        }

        for (const tab of tabs) {
            SyncNestedParams(tab, tab.getAttribute("otab-name") === tabName, push);
        }

        lastTab = tabName;
        pushHistory = true;
        container.currentTab = tabName;

        if (scroll && canScroll) {
            ScrollParent(container).scrollTop = 0;
        }

        for (const tab of tabs) {
            if (tab.getAttribute("otab-name") === tabName) {
                SendPageOpen(tab, tabName);
            }
        }
        SendPageOpen(container, tabName);
    }

    container.switch = SwitchTab;
    container.currentTab = null;

    for (const button of buttons) {
        if (button.innerHTML.trim() === "") {
            button.innerText = button.getAttribute("otab-button");
        }
        button.addEventListener("click", (e) => {
            // a button inside this one was clicked instead
            if (e.target.closest("[otab-button]") !== button) {
                return;
            }
            SwitchTab(button.getAttribute("otab-button"));
        });
    }

    // a moment later, so the page's own js can listen to page-open first
    setTimeout(() => {
        // it was already switched by then
        if (container.currentTab !== null) {
            return;
        }

        const param = getParam(name);
        if (param !== undefined) {
            SwitchTab(param, false);
        } else if (sidebar !== null && mobileQuery.matches) {
            // goes in the url, so going back from a tab ends up here again
            SwitchTab(sidebar.getAttribute("otab-name"), true, false);
        } else if (container.getAttribute("otab-default")) {
            SwitchTab(container.getAttribute("otab-default"), false);
        }
    }, 0);

    if (sidebar !== null) {
        mobileSidebarContainers.push({
            container: container,
            sidebarTab: sidebar.getAttribute("otab-name")
        });
    }
}

function LoadOTabs() {
    for (const container of document.querySelectorAll("[otab-container]")) {
        if (initializedContainers.has(container)) {
            continue;
        }
        initializedContainers.add(container);
        LoadContainer(container);
    }
}

function OnBreakpoint(e) {
    for (const entry of mobileSidebarContainers) {
        // gone with the page it was on
        if (!entry.container.isConnected) {
            continue;
        }

        const defaultTab = entry.container.getAttribute("otab-default");
        if (e.matches) {
            // to mobile, always start on the sidebar
            entry.container.switch(entry.sidebarTab);
        } else if (entry.container.currentTab === entry.sidebarTab && defaultTab) {
            // to desktop, keep the open tab unless that was the sidebar
            entry.container.switch(defaultTab);
        }
    }
}

function OnPopState(e) {
    // going to another page, the site's router handles that
    if (!isSamePage(e)) {
        return;
    }

    for (const container of document.querySelectorAll("[otab-container]")) {
        if (typeof container.switch !== "function") {
            continue;
        }

        const param = getParam(container.getAttribute("otab-container"));
        if (param !== undefined) {
            container.switch(param, false);
        } else if (container.hasAttribute("otab-no-history")) {
            // never in the url, so that says nothing about which tab was open
            continue;
        } else if (container.getAttribute("otab-default")) {
            container.switch(container.getAttribute("otab-default"), false);
        }
    }
}

export function InitOTabs() {
    window.addEventListener("popstate", OnPopState);
    mobileQuery.addEventListener("change", OnBreakpoint);
    OnPageChange(LoadOTabs);
}
