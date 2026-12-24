// builds the icon packs in src/icons. run it after updating a pack:
//   cd frontend/scripts/icons && bun install && bun run build && bun run compare
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { BuildIconFont, IconFontCss, SvgToGlyph } from "../../src/vite/icon-font.js";

const here = path.dirname(fileURLToPath(import.meta.url));
const modules = path.join(here, "node_modules");
const out = path.resolve(here, "../../src/icons");

const lucideFolder = path.join(modules, "lucide-static/icons");
const lucideCredit = `Lucide ${Version("lucide-static")}, ISC license, see licenses/lucide.txt`;

// what tirian's own widgets use, and the lucide icon each one is.
// add it to TirianIcons in src/icons.js too
const tirianIcons = {
    "close": "x",
    "search": "search",
    "zoom-in": "zoom-in",
    "zoom-out": "zoom-out",
    "previous": "chevron-left",
    "next": "chevron-right",
    "loading": "loader-circle",
    "image": "image-plus",
    "video": "file-video",
    "audio": "file-audio",
    "upload": "file-up",
    "dev": "wrench",
    "server": "server",
    "computer": "computer",
    "warning": "triangle-alert",
    "admin": "shield",
    "info": "info",
    "success": "check",
    "error": "circle-slash",
};

function Version(name) {
    return JSON.parse(fs.readFileSync(path.join(modules, name, "package.json"), "utf8")).version;
}

async function WritePack(file, icons, { credit, selectors, shared }) {
    const { woff2, codes } = await BuildIconFont(file, icons);
    const css = IconFontCss(file, file + ".woff2", codes, selectors, shared);
    fs.writeFileSync(path.join(out, file + ".woff2"), woff2);
    fs.writeFileSync(path.join(out, file + ".css"), `/*! ${credit} */\n${css}`);
    console.log(file, Object.keys(codes).length + " icons", Math.round(woff2.length / 1024) + " KB");
}

async function ReadIcons(folder, strokeWidth = null) {
    const icons = {};
    for (const svg of fs.readdirSync(folder).sort()) {
        if (svg.endsWith(".svg")) {
            const text = fs.readFileSync(path.join(folder, svg), "utf8");
            icons[path.basename(svg, ".svg")] = await SvgToGlyph(text, strokeWidth);
        }
    }
    return icons;
}

async function BuildLucide(suffix, strokeWidth) {
    await WritePack("lucide" + suffix, await ReadIcons(lucideFolder, strokeWidth), {
        credit: lucideCredit,
        selectors: (name) => [
            `.lucide-${name}${suffix}`,
            `.icon-${name}${suffix}`,
            `[data-lucide="${name}${suffix}"]`,
        ],
        shared: ["[class*=\"lucide-\"]", "[class*=\"icon-\"]", "[data-lucide]"],
    });
}

async function BuildIconoir(suffix, folder) {
    await WritePack("iconoir" + suffix, await ReadIcons(path.join(modules, "iconoir/icons", folder)), {
        credit: `Iconoir ${Version("iconoir")}, MIT license, see licenses/iconoir.txt`,
        selectors: (name) => [`.iconoir-${name}${suffix}`],
        shared: ["[class*=\"iconoir-\"]"],
    });
}

async function BuildTirian() {
    const icons = {};
    for (const name in tirianIcons) {
        const text = fs.readFileSync(path.join(lucideFolder, tirianIcons[name] + ".svg"), "utf8");
        icons[name] = await SvgToGlyph(text);
    }
    await WritePack("tirian", icons, {
        credit: lucideCredit,
        selectors: (name) => [`.tirian-${name}`],
        shared: Object.keys(icons).map((name) => `.tirian-${name}`),
    });
}

// phosphor comes as fonts already
function CopyPhosphor(suffix, folder, font) {
    const from = path.join(modules, "@phosphor-icons/web/src", folder);
    const file = "phosphor" + suffix;
    fs.copyFileSync(path.join(from, font + ".woff2"), path.join(out, file + ".woff2"));

    const css = fs.readFileSync(path.join(from, "style.css"), "utf8")
        .replace(/src:[^;]+;/, `src: url("./${file}.woff2") format("woff2");`);
    const credit = `Phosphor ${Version("@phosphor-icons/web")}, MIT license, see licenses/phosphor.txt`;
    fs.writeFileSync(path.join(out, file + ".css"), `/*! ${credit} */\n@layer tirian {\n${css.trim()}\n}\n`);
    console.log(file, "copied");
}

fs.mkdirSync(path.join(out, "licenses"), { recursive: true });
fs.copyFileSync(path.join(modules, "lucide-static/LICENSE"), path.join(out, "licenses/lucide.txt"));
fs.copyFileSync(path.join(modules, "iconoir/LICENSE"), path.join(out, "licenses/iconoir.txt"));
fs.copyFileSync(path.join(modules, "@phosphor-icons/web/LICENSE"), path.join(out, "licenses/phosphor.txt"));

await BuildTirian();

await BuildLucide("-thin", 1);
await BuildLucide("-light", 1.5);
await BuildLucide("", 2);
await BuildLucide("-bold", 2.75);

await BuildIconoir("", "regular");
await BuildIconoir("-solid", "solid");

CopyPhosphor("-thin", "thin", "Phosphor-Thin");
CopyPhosphor("-light", "light", "Phosphor-Light");
CopyPhosphor("", "regular", "Phosphor");
CopyPhosphor("-bold", "bold", "Phosphor-Bold");
CopyPhosphor("-fill", "fill", "Phosphor-Fill");
CopyPhosphor("-duotone", "duotone", "Phosphor-Duotone");
