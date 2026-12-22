import { D2 } from "../d2.js";
import { removeItemAll } from "../utils/array.js";

function BaseRenderer(item, key) {
    return D2.Text("p", item[key]);
}

// a list you can go through with the arrow keys and search from an input
export class EasySelector {
    output = null;
    input = null;
    callback = null;
    renderer = null;
    options = null;

    // what's visible right now
    items = [];
    elements = [];

    // everything that's rendered, visible or not
    allItems = [];
    allElements = [];

    // category headers with the indexes (into all*) of the items under them
    groups = [];
    lastQuery = "";
    typeaheadTimeout = null;

    index = 0;
    lastName = null;
    key = "name";

    multiselect = false;
    selected = []; // always an array

    // options
    // searchType: "find" filters while typing, "none" leaves the input to you
    // typeahead: jump to the first match instead of hiding the rest
    // onFilter(count, query): runs after every search
    constructor(output, input, callback, renderer = BaseRenderer, options = { searchType: "find" }) {
        this.output = output;
        this.input = input;
        this.callback = callback;
        this.renderer = renderer;
        this.options = options;

        this.input.addEventListener("keydown", (e) => {
            // enter also picks a word in japanese and chinese keyboards
            if (e.isComposing) return;

            if (e.key === "ArrowUp") {
                e.preventDefault();
                this.ClearTypeahead();
                this.Move(-1);
                this.ScrollToSelected();
            } else if (e.key === "ArrowDown") {
                e.preventDefault();
                this.ClearTypeahead();
                this.Move(1);
                this.ScrollToSelected();
            } else if (e.key === "Enter" && this.items.length > 0) {
                e.preventDefault();
                this.Click(this.index);
            }
        });

        this.input.addEventListener("input", () => {
            if (this.options.searchType === "find") {
                this.Search();
            }
        });
    }

    Search() {
        this.lastQuery = this.input.value;
        const firstMatch = this.Filter(this.input.value);

        if (this.options.typeahead !== true) {
            this.index = 0;
            this.Move(0);
            return;
        }

        // forget what was typed after a second of no typing
        clearTimeout(this.typeaheadTimeout);
        this.typeaheadTimeout = setTimeout(() => {
            this.ClearTypeahead();
        }, 1000);

        // jump to the first match but leave everything navigable
        if (firstMatch !== -1) {
            this.index = firstMatch;
            this.Move(0);
            this.ScrollToSelected();
        }
    }

    Move(direction) {
        const newIndex = this.index + direction;
        if (newIndex < 0 || newIndex >= this.items.length) return;

        this.index = newIndex;
        this.lastName = this.items[this.index][this.key];

        this.elements.forEach((el) => el.classList.remove("selected"));
        this.elements[this.index].classList.add("selected");
    }

    // keeps the highlighted item in view when the list scrolls
    ScrollToSelected() {
        const element = this.elements[this.index];
        if (element) element.scrollIntoView({ block: "nearest" });
    }

    // highlights an item by its name, without running the callback
    SetDefaults(names) {
        for (const name of names) {
            const index = this.items.findIndex((item) => item[this.key] === name);
            if (index !== -1) {
                this.index = index;
                this.Move(0);
            }
        }
    }

    // makes an item the selected one, without running the callback
    Select(index) {
        const item = this.items[index];
        if (!item) return;

        if (this.multiselect) {
            if (this.selected.includes(item)) {
                this.elements[index].classList.remove("ms-selected");
                removeItemAll(this.selected, item);
            } else {
                this.elements[index].classList.add("ms-selected");
                this.selected.push(item);
            }
        } else {
            this.allElements.forEach((el) => el.classList.remove("ms-selected"));
            this.selected = [item];
            this.elements[index].classList.add("ms-selected");
        }
    }

    Click(index) {
        const item = this.items[index];
        if (!item) return;

        this.Select(index);
        this.callback(item);
    }

    // 0 = starts with the query, 1 = a word starts with it, 2 = just contains it, -1 = no match
    Score(text, query) {
        if (query === "") return 0;

        text = String(text ?? "").toLowerCase();

        let best = -1;
        let from = 0;
        while (true) {
            const at = text.indexOf(query, from);
            if (at === -1) break;

            if (at === 0) return 0;

            if (!/[\p{L}\p{N}]/u.test(text[at - 1])) {
                best = 1;
            } else if (best === -1) {
                best = 2;
            }
            from = at + 1;
        }
        return best;
    }

    Filter(query) {
        query = query.trim().toLowerCase();

        if (this.options.typeahead === true) {
            return this.FilterTypeahead(query);
        }

        this.items = [];
        this.elements = [];

        // best matches first inside each group, ties keep their original order
        for (const group of this.groups) {
            const matches = [];
            const rest = [];

            for (const i of group.indexes) {
                const score = this.Score(this.allItems[i][this.key], query);
                if (score === -1) {
                    rest.push(i);
                } else {
                    matches.push({ i, score });
                }
            }

            matches.sort((a, b) => {
                if (a.score !== b.score) return a.score - b.score;
                return a.i - b.i;
            });

            if (group.header !== null) {
                this.output.appendChild(group.header);
                group.header.classList.toggle("selector-hidden", group.redundant || matches.length === 0);
            }

            for (const match of matches) {
                const element = this.allElements[match.i];
                element.classList.remove("selector-hidden");
                this.output.appendChild(element);
                this.items.push(this.allItems[match.i]);
                this.elements.push(element);
            }

            for (const i of rest) {
                const element = this.allElements[i];
                element.classList.add("selector-hidden");
                element.classList.remove("selected");
                this.output.appendChild(element);
            }
        }

        if (this.options.onFilter) {
            this.options.onFilter(this.items.length, query);
        }
    }

    // dims non-matches instead of hiding them, returns the index of the first match or -1
    FilterTypeahead(query) {
        let firstMatch = -1;

        for (let i = 0; i < this.allItems.length; i++) {
            // classic typeahead, only match from the start of the name
            const name = String(this.allItems[i][this.key] ?? "").toLowerCase();
            const matches = name.startsWith(query);

            this.allElements[i].classList.toggle("typeahead-dim", !matches);

            if (matches && query !== "" && firstMatch === -1) {
                firstMatch = i;
            }
        }

        return firstMatch;
    }

    // arrow keys drop the typed search so you can move freely again
    ClearTypeahead() {
        if (this.options.typeahead !== true) return;

        clearTimeout(this.typeaheadTimeout);
        this.typeaheadTimeout = null;

        if (this.lastQuery === "") return;

        this.input.value = "";
        this.lastQuery = "";
        this.allElements.forEach((el) => el.classList.remove("typeahead-dim"));
    }

    clearSearchAndReset() {
        clearTimeout(this.typeaheadTimeout);
        this.typeaheadTimeout = null;

        this.input.value = "";
        this.lastQuery = "";
        this.Filter("");

        // put the highlight back on the selected item
        this.index = 0;
        if (this.selected.length > 0) {
            const selectedIndex = this.items.indexOf(this.selected[0]);
            if (selectedIndex !== -1) {
                this.index = selectedIndex;
            }
        }
        this.Move(0);
    }

    // items can have { category: "Name" } between them, that's a header for the ones after it
    // defaultSelection is an index that doesn't count the headers, and it does run the callback
    Set(items, key, multiselect = false, defaultSelection = null) {
        this.multiselect = multiselect;
        this.key = key;
        this.index = 0;
        this.allItems = [];
        this.allElements = [];
        this.groups = [];
        this.output.replaceChildren();

        D2._appendChildren(this.output, () => {
            this.Render(items);
        });

        this.items = this.allItems.slice();
        this.elements = this.allElements.slice();

        const lastIndex = this.items.findIndex((item) => item[this.key] === this.lastName);
        if (lastIndex !== -1) {
            this.index = lastIndex;
        }

        if (defaultSelection !== null) {
            this.Click(defaultSelection);
        }

        if (this.selected.length > 0) {
            const selectedIndex = this.items.findIndex((item) => item[this.key] === this.selected[0][this.key]);
            if (selectedIndex !== -1) {
                this.index = selectedIndex;
            }
        }

        this.Move(0);
    }

    Render(items) {
        let group = null;

        for (const item of items) {
            if (item.category !== undefined && item.category !== null) {
                // two headers in a row, the last one wins
                if (group !== null && group.header !== null && group.indexes.length === 0) {
                    group.header.innerText = item.category;
                    continue;
                }
                group = { header: D2.Text("h1", item.category), indexes: [], redundant: false };
                this.groups.push(group);
                continue;
            }

            if (group === null) {
                group = { header: null, indexes: [], redundant: false };
                this.groups.push(group);
            }

            const element = this.renderer(item, this.key);
            this.output.appendChild(element);

            for (const selected of this.selected) {
                if (selected[this.key] === item[this.key]) {
                    element.classList.add("ms-selected");
                }
            }

            group.indexes.push(this.allItems.length);
            this.allItems.push(item);
            this.allElements.push(element);

            // look up the visible index at click time since filtering shifts it
            element.addEventListener("click", () => {
                const visibleIndex = this.elements.indexOf(element);
                if (visibleIndex !== -1) {
                    this.Click(visibleIndex);
                }
            });
        }

        // a header that just repeats its only item is noise (eg. Unspecified > Unspecified)
        for (const group of this.groups) {
            if (group.header === null || group.indexes.length !== 1) continue;

            const itemText = String(this.allItems[group.indexes[0]][this.key] ?? "");
            if (itemText.trim().toLowerCase() === group.header.innerText.trim().toLowerCase()) {
                group.redundant = true;
                group.header.classList.add("selector-hidden");
            }
        }
    }
}
