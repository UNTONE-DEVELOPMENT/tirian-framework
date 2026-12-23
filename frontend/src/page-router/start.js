import "../css/page-router.css";
import { PageRouter } from "./page-router.js";

// only in the build when the PageRouter plugin is on, see virtual:tirian/page-router
export function StartPageRouter() {
    PageRouter.Start();
}
