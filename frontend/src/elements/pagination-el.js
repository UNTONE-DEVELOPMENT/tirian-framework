import { D2 } from "../d2.js";
import { getParam, insertParam, removeParam } from "../utils/url-query.js";

const SMALL_SCREEN = 600;

// page buttons, every one with the same link-id shows the same page and that's its name in the url too
export class PaginationEl extends HTMLElement {
    // default texts, replace any of these to change them
    static strings = {
        previous: "Previous page",
        next: "Next page",
    };

    // zero based, it's one higher in the url and on the buttons
    page = 0;
    perPage = 1;
    total = 0;
    numbers = null;

    get key() {
        return this.getAttribute("link-id");
    }

    get lastPage() {
        return Math.max(0, Math.ceil(this.total / this.perPage) - 1);
    }

    // the page the url asks for
    UrlPage() {
        const page = parseInt(getParam(this.key, "1")) - 1;
        if (isNaN(page) || page < 0) {
            return 0;
        }
        return page;
    }

    // starts on the url's page and sends a "page" event for it, the linked ones follow
    // reset goes back to the first page, broadcast false is for when that page is loaded already
    initialize(perPage, total, { reset = false, broadcast = true } = {}) {
        let page = this.UrlPage();
        if (reset) {
            page = 0;
            removeParam(this.key, false);
        }

        for (const pagination of this.linked()) {
            pagination.perPage = perPage;
            pagination.total = total;
        }
        this.setPage(page);
        if (broadcast) {
            this.broadcastPage();
        }
    }

    // for when the amount changes later, like after a search
    setTotal(total) {
        for (const pagination of this.linked()) {
            pagination.total = total;
            pagination.draw();
        }
    }

    // only shows it, nothing is sent and the url stays
    setPage(page) {
        for (const pagination of this.linked()) {
            pagination.page = page;
            pagination.draw();
        }
    }

    // what the buttons do
    openPage(page) {
        this.setPage(Math.min(Math.max(page, 0), this.lastPage));
        this.broadcastPage();
    }

    broadcastPage() {
        insertParam(this.key, this.page + 1);

        const event = new Event("page");
        event.page = this.page;
        this.dispatchEvent(event);
    }

    // this one too
    linked() {
        const linked = new Set([this]);
        if (this.key !== null) {
            for (const pagination of document.querySelectorAll(`pagination-el[link-id="${CSS.escape(this.key)}"]`)) {
                linked.add(pagination);
            }
        }
        return linked;
    }

    build() {
        const previous = this.createArrow("previous", -1);
        this.numbers = D2.Div();
        const next = this.createArrow("next", 1);
        this.replaceChildren(previous, this.numbers, next);
    }

    createArrow(name, direction) {
        const arrow = D2.BaseButton("", "button pagination-arrow", () => {
            D2.TirianIcon(name);
        });
        arrow.type = "button";
        arrow.setAttribute("aria-label", PaginationEl.strings[name]);
        arrow.setAttribute("tooltip", PaginationEl.strings[name]);
        arrow.addEventListener("click", () => {
            const page = this.page + direction;
            if (page >= 0 && page <= this.lastPage) {
                this.openPage(page);
            }
        });
        return arrow;
    }

    draw() {
        this.hidden = this.total < 1;
        if (this.numbers === null) {
            this.build();
        }

        this.numbers.replaceChildren(...this.visibleNumbers().map((number) => {
            const outer = D2.Div("", () => {
                const button = D2.BaseButton(number.number, "");
                button.type = "button";
            });
            outer.classList.toggle("selected", number.number === this.page + 1);
            outer.classList.toggle("special", number.special);
            outer.addEventListener("click", () => {
                this.openPage(number.number - 1);
            });
            return outer;
        }));
    }

    // the ones around the current page. special ones are the first and last page when they're further away
    visibleNumbers() {
        let count = parseInt(this.getAttribute("buttons") ?? "7");
        if (window.innerWidth < SMALL_SCREEN) {
            count -= 2;
        }
        const current = this.page + 1;
        const last = this.lastPage + 1;

        let start = current - Math.floor(count / 2);
        let end = start + count - 1;
        if (start < 1) {
            start = 1;
            end = Math.min(count, last);
        }
        if (end > last) {
            end = last;
            start = Math.max(end - count + 1, 1);
        }

        const numbers = [];
        for (let number = start; number <= end; number++) {
            numbers.push({ number, special: false });
        }
        if (start !== 1 && start !== current) {
            numbers[0] = { number: 1, special: true };
        }
        if (end !== last && end !== current) {
            numbers[numbers.length - 1] = { number: last, special: true };
        }
        return numbers;
    }
}

if (customElements.get("pagination-el") === undefined) {
    customElements.define("pagination-el", PaginationEl);
}
