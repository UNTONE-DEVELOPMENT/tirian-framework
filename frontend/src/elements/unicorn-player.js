import { D2 } from "../d2.js";

export class Unicorn {
    // the site's own copy, tirian doesn't ship it
    static src = "/js/unicornStudio.umd.js";
    static loading = null;

    static async Load() {
        if (window.UnicornStudio !== undefined) {
            return window.UnicornStudio;
        }
        if (Unicorn.loading === null) {
            Unicorn.loading = new Promise((resolve, reject) => {
                const script = D2.CustomPlus("script", "", { src: Unicorn.src });
                const fail = () => {
                    // so the next call tries again
                    Unicorn.loading = null;
                    script.remove();
                    reject(new Error("unicorn studio didn't load from " + Unicorn.src));
                };
                script.addEventListener("load", () => {
                    if (window.UnicornStudio === undefined) {
                        fail();
                        return;
                    }
                    resolve(window.UnicornStudio);
                });
                script.addEventListener("error", fail);
                document.head.appendChild(script);
            });
        }
        return Unicorn.loading;
    }

    static async AddScene(options) {
        const studio = await Unicorn.Load();
        const scene = await studio.addScene(options);
        // without webgl it only puts the scene's text on the page and says it worked
        if (scene.fallbackOnly === true) {
            scene.destroy();
            throw new Error("unicorn studio needs webgl2, this browser doesn't have it");
        }
        return scene;
    }
}

// <unicorn-player src="" width="" height=""> for blog posts
export class UnicornPlayer extends HTMLElement {
    scene = null;
    // goes up on every connect and disconnect, so a late scene knows it's not wanted
    generation = 0;

    async connectedCallback() {
        this.generation++;
        const generation = this.generation;

        const container = D2.Div("");
        container.id = "unicorn-" + Math.random().toString(36).slice(2, 8);
        this.replaceChildren(container);

        let scene;
        try {
            await Unicorn.Load();
            if (generation !== this.generation) return;

            scene = await Unicorn.AddScene({
                elementId: container.id,
                fps: this.getNumber("fps", 60),
                scale: this.getNumber("scale", 1),
                dpi: this.getNumber("dpi", 1),
                filePath: this.getAttribute("src"),
                fixed: this.hasAttribute("fixed"),
                lazyLoad: this.hasAttribute("lazy"),
                width: this.getNumber("width", 1280),
                height: this.getNumber("height", 720),
            });
        } catch (e) {
            if (generation !== this.generation) return;
            console.error(e);
            this.dispatchEvent(new Event("failed"));
            return;
        }

        if (generation !== this.generation) {
            scene.destroy();
            return;
        }
        this.scene = scene;
        this.dispatchEvent(new Event("ready"));
    }

    disconnectedCallback() {
        this.generation++;
        if (this.scene !== null) {
            this.scene.destroy();
            this.scene = null;
        }
    }

    getNumber(name, fallback) {
        const value = parseFloat(this.getAttribute(name));
        if (Number.isNaN(value)) {
            return fallback;
        }
        return value;
    }
}

if (!customElements.get("unicorn-player")) {
    customElements.define("unicorn-player", UnicornPlayer);
}
