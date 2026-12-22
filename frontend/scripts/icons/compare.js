// draws every icon from the fonts and from its svg, and lists the ones that look different.
// those also go in compare/ as a picture, the svg in red with the font over it in blue
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { Resvg } from "@resvg/resvg-js";
import wawoff2 from "wawoff2";

const here = path.dirname(fileURLToPath(import.meta.url));
const modules = path.join(here, "node_modules");
const built = path.resolve(here, "../../src/icons");
const sheets = path.join(here, "compare");

const CELL = 96;
const COLUMNS = 20;
const PER_SHEET = 400;
// how much of the icon's own ink can be different
const LIMIT = 0.04;

function Draw(body, height, fontFiles) {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${CELL * COLUMNS}" height="${height}">${body}</svg>`;
    return new Resvg(svg, {
        background: "white",
        font: { fontFiles, loadSystemFonts: false },
    }).render();
}

function CellPosition(i) {
    return [(i % COLUMNS) * CELL, Math.floor(i / COLUMNS) * CELL];
}

function DrawSvg(file, i, strokeWidth) {
    const [x, y] = CellPosition(i);
    let svg = fs.readFileSync(file, "utf8").replace(/<\?xml.*?\?>|<!--.*?-->/gs, "");
    svg = svg.replace(/<svg[^>]*>/s, (tag) => {
        tag = tag.replace(/\s(width|height)="[^"]*"/g, "");
        return tag.replace("<svg", `<svg x="${x}" y="${y}" width="${CELL}" height="${CELL}"`);
    });
    if (strokeWidth !== null) {
        svg = svg.replace(/stroke-width="[^"]*"/g, `stroke-width="${strokeWidth}"`);
    }
    return svg;
}

function DrawGlyph(font, code, i, colour) {
    const [x, y] = CellPosition(i);
    return `<text x="${x}" y="${y + CELL * 0.875}" fill="${colour}" font-family="${font}" font-size="${CELL}">&#x${code};</text>`;
}

async function Compare(file, folder, suffix, strokeWidth = null) {
    const css = fs.readFileSync(path.join(built, file + ".css"), "utf8");
    const codes = {};
    for (const [, name, code] of css.matchAll(/^\.(?:lucide|iconoir)-([a-z0-9-]+)::before[^{]*\{content:"\\([0-9a-f]+)"/gm)) {
        codes[name.slice(0, name.length - suffix.length)] = code;
    }

    const ttf = path.join(sheets, file + ".ttf");
    fs.writeFileSync(ttf, await wawoff2.decompress(fs.readFileSync(path.join(built, file + ".woff2"))));

    const names = Object.keys(codes);
    const off = [];
    for (let start = 0; start < names.length; start += PER_SHEET) {
        const part = names.slice(start, start + PER_SHEET);
        const height = Math.ceil(part.length / COLUMNS) * CELL;

        let svgs = "";
        let glyphs = "";
        part.forEach((name, i) => {
            svgs += DrawSvg(path.join(folder, name + ".svg"), i, strokeWidth);
            glyphs += DrawGlyph(file, codes[name], i, "black");
        });

        const wanted = Draw(svgs, height, []);
        const got = Draw(glyphs, height, [ttf]);
        const a = wanted.pixels;
        const b = got.pixels;

        part.forEach((name, i) => {
            const [x, y] = CellPosition(i);
            let different = 0;
            let ink = 0;
            for (let row = y; row < y + CELL; row++) {
                for (let column = x; column < x + CELL; column++) {
                    const at = (row * CELL * COLUMNS + column) * 4;
                    different += Math.abs(a[at] - b[at]);
                    ink += 255 - a[at];
                }
            }
            const share = different / Math.max(ink, 1);
            if (share > LIMIT) {
                off.push([name, share]);
            }
        });
    }

    off.sort((x, y) => y[1] - x[1]);
    console.log(`${file}: ${names.length} icons, ${off.length} off`);
    for (const [name, share] of off) {
        console.log(`    ${name} ${Math.round(share * 100)}%`);
    }

    if (off.length > 0) {
        let both = "";
        off.forEach(([name], i) => {
            both += DrawSvg(path.join(folder, name + ".svg"), i, strokeWidth).replace(/currentColor|black/g, "red");
            both += DrawGlyph(file, codes[name], i, "#0000ff80");
        });
        const height = Math.ceil(off.length / COLUMNS) * CELL;
        fs.writeFileSync(path.join(sheets, file + ".png"), Draw(both, height, [ttf]).asPng());
    }
}

fs.mkdirSync(sheets, { recursive: true });
const lucide = path.join(modules, "lucide-static/icons");
await Compare("lucide-thin", lucide, "-thin", 1);
await Compare("lucide-light", lucide, "-light", 1.5);
await Compare("lucide", lucide, "", 2);
await Compare("lucide-bold", lucide, "-bold", 2.75);
await Compare("iconoir", path.join(modules, "iconoir/icons/regular"), "");
await Compare("iconoir-solid", path.join(modules, "iconoir/icons/solid"), "-solid");
