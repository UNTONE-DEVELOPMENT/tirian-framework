import "../css/index.css";
import "../css/admin.css";
import { InitDebugPanel, InitTooltips } from "../ui/index.js";
import { ShowErrors } from "./errors.js";
import { ShowOverview } from "./overview.js";
import { ShowServices } from "./services.js";
import { ShowTasks } from "./tasks.js";

const pages = {
    overview: ShowOverview,
    tasks: ShowTasks,
    services: ShowServices,
    errors: ShowErrors,
};

InitDebugPanel();
InitTooltips();

// pages the site adds have no admin-page element, they bring their own script
const el = document.querySelector("[admin-page]");
if (el !== null) {
    pages[el.getAttribute("admin-page")](el);
}
