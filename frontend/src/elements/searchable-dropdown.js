import { D2 } from "../d2.js";
import { Dropdown } from "../ui/dropdown.js";
import { EasySelector } from "../ui/easy-selector.js";

export class SearchableDropdown extends HTMLElement {
    // default texts, replace any of these to change them
    static strings = {
        no_results: "No results",
    };

    constructor() {
        super();
        this.callback = null;
        this.selectedObj = null;
        this.dropdown = null;
        this.dropdownButton = null;
        this.dropdownContent = null;
        this.items = [];
        this.keyname = "name";
        this.arrowKeyDirector = null;
        this.showSelected = true;
        // false swaps the search box for typeahead, searchable="false" does the same from html
        this.searchable = true;
    }

    // items: [{ name: "One" }, { category: "Header" }, { name: "Two" }], keyname is the field to show
    // defaultSelected is an index that doesn't count categories, null starts empty
    // dropdownText stays on the button instead of what's selected
    // callback(item, previous) also runs for the default
    create(items = [], keyname = "name", defaultSelected = 0, dropdownText = "", callback = null) {
        if (this.getAttribute("searchable") === "false") {
            this.searchable = false;
        }

        // making it again replaces the old one
        if (this.dropdown !== null) {
            this.dropdown.destroy();
            this.replaceChildren();
        }

        this.callback = callback;
        this.items = items;
        this.keyname = keyname;
        this.selectedObj = null;
        this.showSelected = dropdownText === "" || dropdownText === null;

        let text = dropdownText;
        if (this.showSelected) {
            text = "";
            const first = items.find((item) => item.category === undefined || item.category === null);
            if (first !== undefined) {
                text = first[keyname];
            }
            // placeholder="..." shows until something's picked, pass null as the default to start empty
            if (defaultSelected === null && this.hasAttribute("placeholder")) {
                text = this.getAttribute("placeholder");
            }
        }

        let inner, search, empty;
        D2._appendChildren(this, () => {
            this.dropdownButton = D2.BaseButton(text, `${this.className} dropdown`.trim());
            this.dropdownButton.type = "button";

            this.dropdownContent = D2.Div("dropdown-content", () => {
                D2.Div("dropdown-search-container", () => {
                    D2.TirianIcon("search");
                    search = D2.Custom("input", "dropdown-search");
                });
                inner = D2.Div("dropdown-inner");
                empty = D2.Text("p", SearchableDropdown.strings.no_results, "dropdown-empty selector-hidden");
            });
        });
        search.autocomplete = "off";

        if (!this.searchable) {
            this.dropdownContent.classList.add("no-search");
            // it's only there for the keys, so don't open a phone's keyboard
            search.inputMode = "none";
        }

        this.dropdown = new Dropdown(this.dropdownContent, this.dropdownButton);

        this.arrowKeyDirector = new EasySelector(inner, search, (item) => this.onSelect(item), undefined, {
            searchType: "find",
            typeahead: !this.searchable,
            onFilter: (count) => {
                empty.classList.toggle("selector-hidden", count > 0);
                this.dropdownContent.scrollTop = 0;
            },
        });
        this.arrowKeyDirector.Set(items, keyname, false, defaultSelected);

        this.dropdownContent.addEventListener("open", () => {
            this.arrowKeyDirector.ScrollToSelected();
        });
        // forget the search when the dropdown goes away
        this.dropdownContent.addEventListener("close", () => {
            this.arrowKeyDirector.clearSearchAndReset();
        });
    }

    onSelect(item) {
        const previous = this.selectedObj;

        this.dropdown.close();
        this.selectedObj = item;
        if (this.showSelected) {
            this.dropdownButton.innerText = item[this.keyname];
        }

        if (this.callback !== null) {
            this.callback(item, previous);
        }
        this.dispatchEvent(new CustomEvent("change", {
            detail: item,
            bubbles: true,
            composed: true,
        }));
    }

    // swaps the list without running the callback, what's selected stays. items need a value field
    setItems(items) {
        const value = this.value;
        const input = this.arrowKeyDirector.input;
        const query = input.value;
        const scroll = this.dropdownContent.scrollTop;

        this.items = items;
        this.arrowKeyDirector.selected = [];
        this.arrowKeyDirector.Set(items, this.keyname);
        this.value = value;

        // it can be open and in use
        if (query !== "") {
            input.value = query;
            this.arrowKeyDirector.Search();
        }
        this.dropdownContent.scrollTop = scroll;
    }

    // like a select's, for items that have a value field
    get value() {
        if (this.selectedObj === null) {
            return "";
        }
        return this.selectedObj.value ?? "";
    }

    // changes what's selected without running the callback, same as a select
    set value(value) {
        if (this.arrowKeyDirector === null) return;

        this.arrowKeyDirector.clearSearchAndReset();
        // == so "5" finds 5, a select's values are always text
        const index = this.arrowKeyDirector.items.findIndex((item) => item.value == value);
        if (index === -1) return;

        this.arrowKeyDirector.Select(index);
        this.arrowKeyDirector.index = index;
        this.arrowKeyDirector.Move(0);

        this.selectedObj = this.arrowKeyDirector.items[index];
        if (this.showSelected) {
            this.dropdownButton.innerText = this.selectedObj[this.keyname];
        }
    }

    // the list is on the body while it's open, so it wouldn't go away with this
    disconnectedCallback() {
        if (this.dropdown !== null) {
            this.dropdown.close();
        }
    }
}

if (customElements.get("searchable-dropdown") === undefined) {
    customElements.define("searchable-dropdown", SearchableDropdown);
}
