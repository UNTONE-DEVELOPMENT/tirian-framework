import { PageData } from "./page-data.js";

// same matching as src/Permissions.php, change both. only for showing things, php still has to check
export function HasPermission(permission, defaultValue = false) {
    // not there when logged out
    const groups = PageData("tirian-permissions", []);

    for (const group of groups) {
        if (InList(permission, group.Blocked) && !InList(permission, group.Allowed)) {
            return false;
        }
    }
    for (const group of groups) {
        if (InList(permission, group.Allowed)) {
            return true;
        }
    }
    return defaultValue;
}

function InList(permission, list) {
    const parts = permission.split(".");
    for (const entry of list) {
        if (Matches(entry.split("."), parts)) {
            return true;
        }
    }
    return false;
}

// * is one part, or everything under it when it's last (post.*, *.delete, *.*)
// a permission also covers its parents, so admin.restrict.semi passes a check for admin.restrict
function Matches(split, parts) {
    for (let i = 0; i < split.length; i++) {
        if (i >= parts.length) {
            return true;
        }
        if (split[i] === "*" && i === split.length - 1) {
            return true;
        }
        if (split[i] !== "*" && split[i] !== parts[i]) {
            return false;
        }
    }
    return split.length === parts.length;
}
