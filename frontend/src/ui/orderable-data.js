import { D2 } from "../d2.js";

// a list that can be reordered by dragging, extend it and make render(item) return the element
// set el._dragHandle in render to the part you grab, without one the item can't be dragged
export class OrderableData {
    items = [];
    list = null;
    // which field on an item is its id
    idField = "ID";

    constructor() {
        this.list = D2.Div("orderable-list");
    }

    // override in subclass, runs after anything changes
    change() {}

    // override in subclass
    render(item) {}

    add(item) {
        if (typeof item[this.idField] === "undefined") {
            item[this.idField] = this.getNextID();
        }
        this.items.push(item);

        this._updateOrder();
        this.renderList();
        this.change();
        return item;
    }

    remove(id) {
        this.items = this.items.filter((item) => item[this.idField] !== id);
        this._updateOrder();
        this.renderList();
        this.change();
    }

    update(id, data) {
        const item = this.items.find((item) => item[this.idField] === id);
        if (item) {
            Object.assign(item, data);
            this._updateOrder();
        } else {
            console.warn(`Item with ID ${id} not found.`);
        }
        this.change();
    }

    // direction is -1 for up, 1 for down
    move(id, direction) {
        const index = this.items.findIndex((item) => item[this.idField] === id);
        if (index === -1) return;

        const newIndex = index + direction;
        if (newIndex < 0 || newIndex >= this.items.length) return;

        const currentEl = this.list.children[index];
        const targetEl = this.list.children[newIndex];
        const currentRect = currentEl.getBoundingClientRect();
        const targetRect = targetEl.getBoundingClientRect();

        // slide them past each other, then actually swap
        currentEl.style.transition = "transform 0.2s";
        targetEl.style.transition = "transform 0.2s";
        currentEl.style.transform = `translateY(${targetRect.top - currentRect.top}px)`;
        targetEl.style.transform = `translateY(${currentRect.top - targetRect.top}px)`;

        setTimeout(() => {
            [this.items[index], this.items[newIndex]] = [this.items[newIndex], this.items[index]];

            this._updateOrder();
            this.renderList();
            this.change();
        }, 200);
    }

    getNextID() {
        let highestID = 0;
        for (const item of this.items) {
            const id = parseInt(item[this.idField]);
            if (id > highestID) highestID = id;
        }
        return highestID + 1;
    }

    _updateOrder() {
        this.items.forEach((item, index) => {
            item.Order = index;
        });
    }

    renderList() {
        this.list.innerHTML = "";

        for (const item of this.items) {
            const el = this.render(item);
            this.list.appendChild(el);
            el.classList.add("draggable-element");

            const handle = el._dragHandle;
            if (!handle) continue;

            handle.style.cursor = "grab";
            handle.setAttribute("data-no-drag-scroll", "");
            handle.addEventListener("mousedown", (e) => {
                e.preventDefault();
                this._drag(e, item, el);
            });
        }
    }

    _drag(e, item, el) {
        const rect = el.getBoundingClientRect();
        const offsetY = e.clientY - rect.top;

        const clone = el.cloneNode(true);
        clone.classList.add("dragged-clone");
        clone.style.setProperty("--drag-width", `${el.offsetWidth}px`);
        clone.style.setProperty("--drag-height", `${el.offsetHeight}px`);
        clone.style.left = `${rect.left}px`;
        document.body.appendChild(clone);

        const placeholder = D2.Div("drag-placeholder");
        placeholder.style.setProperty("--placeholder-height", `${el.offsetHeight}px`);
        el.replaceWith(placeholder);

        const onMouseMove = (e) => {
            clone.style.top = `${e.clientY - offsetY}px`;
            const center = e.clientY - offsetY + clone.offsetHeight / 2;

            // goes before the first item whose middle is below the dragged one
            let before = null;
            for (const child of this.list.children) {
                if (child === placeholder) continue;
                const childRect = child.getBoundingClientRect();
                if (center < childRect.top + childRect.height / 2) {
                    before = child;
                    break;
                }
            }
            if (before === null) {
                if (this.list.lastElementChild !== placeholder) {
                    this.list.appendChild(placeholder);
                }
            } else if (placeholder.nextElementSibling !== before) {
                this.list.insertBefore(placeholder, before);
            }
        };

        const onMouseUp = () => {
            document.removeEventListener("mousemove", onMouseMove);
            document.removeEventListener("mouseup", onMouseUp);
            clone.remove();

            // the list was rendered again halfway through the drag
            if (!this.list.contains(placeholder)) return;

            const newIndex = Array.from(this.list.children).indexOf(placeholder);
            this.items.splice(this.items.indexOf(item), 1);
            this.items.splice(newIndex, 0, item);

            this._updateOrder();
            this.renderList();
            this.change();
        };

        onMouseMove(e);
        document.addEventListener("mousemove", onMouseMove);
        document.addEventListener("mouseup", onMouseUp);
    }
}
