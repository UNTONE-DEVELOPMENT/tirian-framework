import fs from "node:fs";
import path from "node:path";

const FILE = "sw.js";

// src/sw.js becomes public/dist/sw.js, ServiceWorker.php serves it from /sw.js
// browsers load it as one plain script, so it gets a build of its own with everything inside
export function serviceWorkerPlugin(root, vite) {
    const file = path.join(root, "src", FILE);
    let code = null;
    return {
        name: "tirian:service-worker",
        apply: "build",
        async buildStart() {
            code = null;
            if (!fs.existsSync(file)) {
                return;
            }
            this.addWatchFile(file);

            const built = await vite.build({
                configFile: false,
                root,
                logLevel: "warn",
                publicDir: false,
                build: {
                    write: false,
                    rollupOptions: {
                        input: file,
                        output: { format: "iife", entryFileNames: FILE },
                    },
                },
            });

            const chunk = built.output[0];
            code = chunk.code;
            for (const id of chunk.moduleIds) {
                if (path.isAbsolute(id) && fs.existsSync(id)) {
                    this.addWatchFile(id);
                }
            }
        },
        generateBundle() {
            if (code !== null) {
                this.emitFile({ type: "asset", fileName: FILE, source: code });
            }
        }
    };
}
