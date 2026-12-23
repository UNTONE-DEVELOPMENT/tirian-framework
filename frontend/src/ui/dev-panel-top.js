import { D2 } from "../d2.js";

// the title and close button every panel in the dev menu starts with, children go left of the button
// title is text, or a function that draws something else
export function DrawPanelTop(title, onClose, children = null) {
    return D2.Div("tirian-dev__top", () => {
        if (typeof title === "function") {
            title();
        } else {
            D2.Text("h3", title);
        }
        D2.Div("tirian-dev__actions", () => {
            if (children !== null) {
                children();
            }
            const close = D2.Custom("button", "tirian-dev__close", () => {
                D2.TirianIcon("close");
            });
            close.ariaLabel = "Close";
            close.addEventListener("click", onClose);
        });
    });
}
