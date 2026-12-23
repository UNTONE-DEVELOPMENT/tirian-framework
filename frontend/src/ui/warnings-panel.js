import { D2 } from "../d2.js";
import { DrawPanelTop } from "./dev-panel-top.js";

export function DrawWarnings(title, warnings, onClose) {
    return D2.Div("tirian-warnings", () => {
        DrawPanelTop(title, onClose);
        for (const warning of warnings) {
            D2.Text("p", warning, "tirian-warnings__warning");
        }
    });
}
