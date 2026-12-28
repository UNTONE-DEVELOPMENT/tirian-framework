import "../css/index.css";
import { StartBase } from "../start-base.js";
import "../css/admin.css";
import { ShowErrors } from "./errors.js";
import { ShowOverview } from "./overview.js";
import { ShowServices } from "./services.js";
import { ShowTasks } from "./tasks.js";

const pages = {
    overview: ShowOverview,
    tasks: ShowTasks,
    services: ShowServices,
    errors: ShowErrors,
    // echarts is big, only this page downloads it
    cyclone: async (el) => {
        const { ShowCyclone } = await import("./cyclone.js");
        ShowCyclone(el);
    },
};

StartBase();

// pages the site adds have no admin-page element, they bring their own script
const el = document.querySelector("[admin-page]");
if (el !== null) {
    pages[el.getAttribute("admin-page")](el);
}
