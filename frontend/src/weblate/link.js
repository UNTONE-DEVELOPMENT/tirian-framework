// linking your weblate account so you get credited for translations, the weblate side is weblate-bridge.js
import { D2 } from "../d2.js";
import { DoRequest } from "../requests.js";
import { PushToast } from "../ui/toasts.js";
import { PageData } from "../utils/page-data.js";

import "./link.css";

// tells the bridge in a weblate iframe who this is, call it on the frame's load
export function Hello(frame) {
    const site = PageData("tirian-weblate");
    const message = {
        source: "tirian-weblate",
        type: "hello",
        name: site.name,
        colour: site.colour,
        texts: site.texts,
    };
    frame.contentWindow.postMessage(message, new URL(site.url).origin);
}

// goes in the settings popup, for someone who's logged in
export class WeblateLink {
    // default texts, replace any of these to change or translate them
    static strings = {
        title: "Weblate account",
        description: "Link it to get credited for your translations",
        link: "Link Weblate",
        linkedTo: (username) => "Linked to " + username,
        unlink: "Unlink",
    };

    elements = {};
    frame = null;

    constructor(outer) {
        this.elements['setting'] = D2.Div("setting", () => {
            D2.Div("info", () => {
                D2.Text("h3", WeblateLink.strings.title);
                this.elements['description'] = D2.Text("h5");
            })
            this.elements['inputarea'] = D2.Div("inputarea");
        })
        this.elements['frame-area'] = D2.Div("weblate-link-frame");

        outer.appendChild(this.elements['setting']);
        outer.appendChild(this.elements['frame-area']);

        window.addEventListener("message", (event) => {
            this.OnMessage(event);
        });

        this.Render();
    }

    Render() {
        let username = PageData("tirian-weblate").username;
        let inputarea = this.elements['inputarea'];
        inputarea.replaceChildren();

        if (username == null) {
            this.elements['description'].innerText = WeblateLink.strings.description;
            inputarea.appendChild(D2.Button(WeblateLink.strings.link, "", () => {
                this.Start();
            }));
            return;
        }

        this.elements['description'].innerText = WeblateLink.strings.linkedTo(username);
        inputarea.appendChild(D2.Image("weblate-link-avatar", PageData("tirian-weblate").url + "/avatar/128/" + encodeURIComponent(username) + ".png"));
        inputarea.appendChild(D2.Button(WeblateLink.strings.unlink, "", () => {
            this.Unlink();
        }));
    }

    async Start() {
        let resp = await DoRequest("POST", "/api/tirian/weblate/link/start");
        if (!resp.success) {
            PushToast({theme: "error", content: resp.message});
            return;
        }

        this.CloseFrame();
        this.frame = D2.CustomPlus("iframe", "weblate-link-iframe", {
            "src": resp.content.Url
        });
        const frame = this.frame;
        frame.addEventListener("load", () => Hello(frame));
        this.elements['frame-area'].appendChild(this.frame);
    }

    CloseFrame() {
        if (this.frame == null) return;
        this.frame.remove();
        this.frame = null;
    }

    OnMessage(event) {
        if (this.frame == null) return;
        if (event.source !== this.frame.contentWindow) return;
        if (event.origin !== new URL(PageData("tirian-weblate").url).origin) return;

        let message = event.data;
        if (message == null || message.source !== "weblate-bridge") return;

        if (message.type === "link-done") {
            PageData("tirian-weblate").username = message.username;
            this.CloseFrame();
            this.Render();
        }
        if (message.type === "link-cancel") {
            this.CloseFrame();
        }
    }

    async Unlink() {
        let resp = await DoRequest("POST", "/api/tirian/weblate/link/unlink");
        if (!resp.success) {
            PushToast({theme: "error", content: resp.message});
            return;
        }

        PageData("tirian-weblate").username = null;
        this.Render();
    }
}
