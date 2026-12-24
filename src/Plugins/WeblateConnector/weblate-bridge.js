// weblate side of a site's /tirian/translate page and account linking, injected into weblate by nginx (sub_filter):
//   <script src="https://.../tirian/weblate-bridge.js" data-sites="https://one.example https://two.example"></script>
// idea from A-pigeon's "INEX Weblate Translation Locator" userscript
// plain js on purpose, it's served as is and has to survive on someone else's page

(function () {
    "use strict";

    // raise it with every change, sites say when weblate still has an older one
    const VERSION = 1;

    // only inside a site's iframe
    if (window.parent === window) return;

    const script = document.currentScript;
    if (script == null) return;

    // the only sites this does anything for. linking hands a site the user's own weblate api token
    const sites = [];
    for (const site of (script.getAttribute("data-sites") || "").split(/[\s,]+/)) {
        if (site === "") continue;
        try {
            sites.push(new URL(site).origin);
        } catch (e) {
        }
    }
    if (sites.length === 0) return;

    // everything that depends on weblate's markup is up here, fix these when a weblate update breaks things
    const PATH_PATTERN = /^\/translate\/[^/]+\/[^/]+\/([^/]+)\//;

    // the site around the iframe, its origin and what it said about itself
    let siteOrigin = null;
    let site = null;

    function currentLanguage() {
        const match = window.location.pathname.match(PATH_PATTERN);
        if (match == null) return null;
        return match[1];
    }

    // the url only has ?checksum= on permalinks, weblate usually moves between units with ?offset=,
    // but the canonical link always points at the current unit
    function currentChecksum() {
        const canonical = document.querySelector("link[rel=canonical]");
        if (canonical) {
            const checksum = new URL(canonical.href, window.location.href).searchParams.get("checksum");
            if (checksum) return checksum;
        }

        const input = document.getElementById("id_checksum");
        if (input && input.value) return input.value;

        return new URLSearchParams(window.location.search).get("checksum");
    }

    function send(message) {
        message.source = "weblate-bridge";
        message.version = VERSION;
        message.lang = currentLanguage();
        window.parent.postMessage(message, siteOrigin);
    }

    let button = null;
    let lastChecksum = null;

    function buildButton() {
        const style = document.createElement("style");
        style.textContent = ".tirian-bridge-button{position:fixed;right:16px;bottom:16px;z-index:2147483000;padding:10px 16px;border:none;border-radius:12px;background:" + site.colour + ";color:#fff;font:600 14px/1.2 system-ui,sans-serif;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.35)}"
            + ".tirian-bridge-button:hover{filter:brightness(1.15)}"
            + ".tirian-bridge-button[disabled]{opacity:.5;cursor:default}";
        document.head.appendChild(style);

        button = document.createElement("button");
        button.className = "tirian-bridge-button";
        button.type = "button";
        button.textContent = site.show;
        button.addEventListener("click", function () {
            const checksum = currentChecksum();
            if (checksum == null) return;
            send({type: "unit", checksum: checksum});
        });
        document.body.appendChild(button);
    }

    // weblate can swap units without a full load, so keep the button in step with the url
    function update() {
        if (button == null) return;
        const checksum = currentChecksum();
        button.disabled = checksum == null;

        // so the site can come back to this string after a reload
        if (checksum !== lastChecksum) {
            lastChecksum = checksum;
            send({type: "current", checksum: checksum, url: window.location.href});
        }
    }

    // linking a weblate account from a site's settings popup
    // the popup opens /accounts/profile/?tirian_link=<code>, weblate's login redirect can lose the code so it's kept for the tab
    const LINK_PARAM = "tirian_link";
    const PROFILE_PATH = "/accounts/profile/";
    const TOKEN_PATTERN = /wlu_[A-Za-z0-9]+/;

    function linkCode() {
        const fromUrl = new URLSearchParams(window.location.search).get(LINK_PARAM);
        try {
            if (fromUrl) {
                sessionStorage.setItem(LINK_PARAM, fromUrl);
                return fromUrl;
            }
            return sessionStorage.getItem(LINK_PARAM);
        } catch (e) {
            return fromUrl;
        }
    }

    function forgetLinkCode() {
        try {
            sessionStorage.removeItem(LINK_PARAM);
        } catch (e) {
        }
    }

    // api token and username off the profile page, null when logged out (weblate redirects to its login page)
    async function readProfile() {
        const response = await fetch(PROFILE_PATH, {credentials: "same-origin"});
        if (!response.ok) return null;
        if (!new URL(response.url).pathname.startsWith(PROFILE_PATH)) return null;

        const html = await response.text();
        const token = html.match(TOKEN_PATTERN);
        const page = new DOMParser().parseFromString(html, "text/html");
        const usernameInput = page.getElementById("id_username");

        let username = null;
        if (usernameInput && usernameInput.value) {
            username = usernameInput.value;
        }

        let foundToken = null;
        if (token) {
            foundToken = token[0];
        }

        return {token: foundToken, username: username};
    }

    function linkElement(tag, className, text) {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text) element.textContent = text;
        return element;
    }

    function linkAccount(avatar, name, label) {
        const account = linkElement("div", "tirian-link-account");
        const image = linkElement("img", "tirian-link-avatar");
        // not every site has pictures
        if (avatar) {
            image.src = avatar;
        } else {
            image.style.visibility = "hidden";
        }
        image.alt = "";
        image.addEventListener("error", function () {
            image.style.visibility = "hidden";
        });
        account.appendChild(image);
        account.appendChild(linkElement("strong", "", name));
        account.appendChild(linkElement("small", "", label));
        return account;
    }

    function buildLinkUi(code, profile, siteUser) {
        const style = document.createElement("style");
        style.textContent = ".tirian-link{position:fixed;inset:0;z-index:2147483001;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(10,12,20,.75);font:14px/1.4 system-ui,sans-serif;color:#fff}"
            + ".tirian-link-card{width:100%;max-width:420px;padding:24px;border-radius:18px;background:#1e2230;box-shadow:0 10px 40px rgba(0,0,0,.5);text-align:center}"
            + ".tirian-link-card h2{margin:0 0 20px;font-size:20px;font-weight:600}"
            + ".tirian-link-accounts{display:flex;align-items:center;justify-content:center;gap:16px;margin-bottom:20px}"
            + ".tirian-link-account{display:flex;flex-direction:column;align-items:center;gap:4px;width:130px;overflow-wrap:anywhere}"
            + ".tirian-link-account small{opacity:.6}"
            + ".tirian-link-avatar{width:72px;height:72px;border-radius:16px;object-fit:cover;background:#2c3142}"
            + ".tirian-link-arrow{font-size:24px;opacity:.6}"
            + ".tirian-link-card p{margin:0 0 20px;opacity:.8}"
            + ".tirian-link-error{color:#ff8a8a;opacity:1!important}"
            + ".tirian-link-buttons{display:flex;gap:10px;justify-content:center}"
            + ".tirian-link-buttons button{padding:10px 18px;border:none;border-radius:12px;font:600 14px/1.2 system-ui,sans-serif;cursor:pointer;background:#2c3142;color:#fff}"
            + ".tirian-link-buttons button.tirian-link-confirm{background:" + site.colour + "}"
            + ".tirian-link-buttons button:hover{filter:brightness(1.15)}"
            + ".tirian-link-buttons button[disabled]{opacity:.5;cursor:default}";
        document.head.appendChild(style);

        const outer = linkElement("div", "tirian-link");
        const card = linkElement("div", "tirian-link-card");
        outer.appendChild(card);

        card.appendChild(linkElement("h2", "", site.linkTitle));

        const accounts = linkElement("div", "tirian-link-accounts");
        let weblateName = profile.username;
        let weblateAvatar = "";
        if (weblateName == null) {
            weblateName = "Your account";
        } else {
            weblateAvatar = "/avatar/128/" + encodeURIComponent(weblateName) + ".png";
        }
        accounts.appendChild(linkAccount(weblateAvatar, weblateName, "Weblate"));
        accounts.appendChild(linkElement("div", "tirian-link-arrow", "\u2192"));
        accounts.appendChild(linkAccount(siteUser.Avatar, siteUser.Name, site.name));
        card.appendChild(accounts);

        const text = linkElement("p", "", site.linkText);
        card.appendChild(text);

        const buttons = linkElement("div", "tirian-link-buttons");
        const cancel = linkElement("button", "", "Cancel");
        cancel.type = "button";
        const confirm = linkElement("button", "tirian-link-confirm", "Link accounts");
        confirm.type = "button";
        buttons.appendChild(cancel);
        buttons.appendChild(confirm);
        card.appendChild(buttons);

        cancel.addEventListener("click", function () {
            forgetLinkCode();
            outer.remove();
            send({type: "link-cancel"});
        });

        confirm.addEventListener("click", async function () {
            confirm.disabled = true;
            cancel.disabled = true;

            let username = "";
            if (profile.username != null) {
                username = profile.username;
            }

            let result = null;
            try {
                const response = await fetch(siteOrigin + "/api/tirian/weblate/link/confirm", {
                    method: "POST",
                    body: new URLSearchParams({code: code, token: profile.token, username: username}),
                });
                result = await response.json();
            } catch (e) {
                result = {success: false, message: "Couldn't reach " + site.name + ", try again"};
            }

            if (!result.success) {
                text.textContent = result.message;
                text.className = "tirian-link-error";
                confirm.disabled = false;
                cancel.disabled = false;
                return;
            }

            forgetLinkCode();
            outer.remove();
            send({type: "link-done", username: result.content.Username});
        });

        document.body.appendChild(outer);
    }

    function buildLinkError(message) {
        const style = document.createElement("style");
        style.textContent = ".tirian-link-error-bar{position:fixed;left:16px;right:16px;bottom:16px;z-index:2147483001;padding:12px 16px;border-radius:12px;background:#5c2330;color:#fff;font:600 14px/1.3 system-ui,sans-serif}";
        document.head.appendChild(style);
        document.body.appendChild(linkElement("div", "tirian-link-error-bar", message));
    }

    async function startLink() {
        const code = linkCode();
        if (code == null) return;

        const profile = await readProfile();
        // logged out, weblate's login page is showing, this runs again once they're back
        if (profile == null) return;

        if (profile.token == null) {
            buildLinkError("Couldn't find your API token on your Weblate profile, let us know on " + site.name + "!");
            return;
        }

        let info = null;
        try {
            const response = await fetch(siteOrigin + "/api/tirian/weblate/link/info", {
                method: "POST",
                body: new URLSearchParams({code: code}),
            });
            info = await response.json();
        } catch (e) {
            info = {success: false, message: "Couldn't reach " + site.name + ", try again"};
        }

        if (!info.success) {
            forgetLinkCode();
            buildLinkError(info.message);
            return;
        }

        buildLinkUi(code, profile, info.content);
    }

    function start() {
        if (currentLanguage() == null) {
            startLink();
            return;
        }

        buildButton();
        update();
        setInterval(update, 500);

        send({type: "ready"});
    }

    function text(value, fallback) {
        if (typeof value !== "string" || value === "") return fallback;
        return value;
    }

    // the site says hello once the frame has loaded. event.origin is the browser's word for who it is, it can't be faked
    window.addEventListener("message", function (event) {
        if (event.source !== window.parent) return;
        if (!sites.includes(event.origin)) return;

        const message = event.data;
        if (message == null || message.source !== "tirian-weblate" || message.type !== "hello") return;
        // once per page
        if (siteOrigin != null) return;

        siteOrigin = event.origin;
        const name = text(message.name, new URL(siteOrigin).host);
        const texts = message.texts || {};
        let colour = text(message.colour, "");
        // goes into a style tag
        if (!/^#[0-9a-fA-F]{3,8}$/.test(colour)) {
            colour = "#3d63c2";
        }
        site = {
            name: name,
            colour: colour,
            show: text(texts.show, "Show on " + name),
            linkTitle: text(texts.linkTitle, "Link to " + name),
            linkText: text(texts.linkText, "Your translations will be credited to your account on " + name + "."),
        };

        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", start);
        } else {
            start();
        }
    });
})();
