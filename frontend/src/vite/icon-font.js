import fs from "node:fs";
import { createRequire } from "node:module";

// turns svgs into an icon font. used by the vite plugin for a site's own icons,
// and by scripts/icons for the packs that come with tirian

// a 24px icon gets 40 units per pixel, so every lucide width lands on whole numbers
const EM = 960;
const DESCENT = 120;

const HIDDEN = ["defs", "clipPath", "mask", "symbol", "title", "desc", "style", "metadata"];
const INHERITED = ["fill", "stroke", "stroke-width", "stroke-linecap", "stroke-linejoin", "stroke-miterlimit", "stroke-dasharray", "fill-rule"];
const EMPTY = ["none", "transparent"];
const WHITE = ["white", "#fff", "#ffffff"];
const START_STYLE = {
    "fill": "black",
    "stroke": "none",
    "stroke-width": "1",
    "stroke-linecap": "butt",
    "stroke-linejoin": "miter",
    "stroke-miterlimit": "4",
    "stroke-dasharray": "none",
    "fill-rule": "nonzero",
};

let tools = null;

// only loaded when there are icons to build
async function LoadTools() {
    if (tools !== null) {
        return tools;
    }

    const require = createRequire(import.meta.url);
    const { DOMParser } = await import("@xmldom/xmldom");
    const svg2ttf = (await import("svg2ttf")).default;
    const wawoff2 = (await import("wawoff2")).default;
    const PathKitInit = (await import("pathkit-wasm/bin/pathkit.js")).default;
    // it would fetch() the wasm itself, which node can't do for files
    const wasmBinary = fs.readFileSync(require.resolve("pathkit-wasm/bin/pathkit.wasm"));
    const PathKit = await PathKitInit({ wasmBinary });

    tools = { DOMParser, svg2ttf, wawoff2, PathKit };
    return tools;
}

function ReadStyle(element, parentStyle) {
    const own = {};
    for (const name of INHERITED) {
        if (element.hasAttribute(name)) {
            own[name] = element.getAttribute(name).trim();
        }
    }
    // style="" wins over the attributes
    for (const rule of (element.getAttribute("style") ?? "").split(";")) {
        const [name, value] = rule.split(":");
        if (value !== undefined && INHERITED.includes(name.trim())) {
            own[name.trim()] = value.trim();
        }
    }
    return { ...parentStyle, ...own };
}

function Multiply(a, b) {
    return [
        a[0] * b[0] + a[2] * b[1],
        a[1] * b[0] + a[3] * b[1],
        a[0] * b[2] + a[2] * b[3],
        a[1] * b[2] + a[3] * b[3],
        a[0] * b[4] + a[2] * b[5] + a[4],
        a[1] * b[4] + a[3] * b[5] + a[5],
    ];
}

function ReadTransform(text, matrix) {
    for (const [, name, inside] of text.matchAll(/(\w+)\s*\(([^)]*)\)/g)) {
        const n = inside.trim().split(/[\s,]+/).map(Number);
        if (name === "matrix") {
            matrix = Multiply(matrix, n);
        } else if (name === "translate") {
            matrix = Multiply(matrix, [1, 0, 0, 1, n[0], n[1] ?? 0]);
        } else if (name === "scale") {
            matrix = Multiply(matrix, [n[0], 0, 0, n[1] ?? n[0], 0, 0]);
        } else if (name === "rotate") {
            const angle = n[0] * Math.PI / 180;
            const x = n[1] ?? 0;
            const y = n[2] ?? 0;
            matrix = Multiply(matrix, [1, 0, 0, 1, x, y]);
            matrix = Multiply(matrix, [Math.cos(angle), Math.sin(angle), -Math.sin(angle), Math.cos(angle), 0, 0]);
            matrix = Multiply(matrix, [1, 0, 0, 1, -x, -y]);
        } else if (name === "skewX") {
            matrix = Multiply(matrix, [1, 0, Math.tan(n[0] * Math.PI / 180), 1, 0, 0]);
        } else if (name === "skewY") {
            matrix = Multiply(matrix, [1, Math.tan(n[0] * Math.PI / 180), 0, 1, 0, 0]);
        }
    }
    return matrix;
}

// every shape as path data
function ShapeToPath(element) {
    const number = (name) => parseFloat(element.getAttribute(name) || "0");
    const tag = element.localName;

    if (tag === "path") {
        return element.getAttribute("d") ?? "";
    }
    if (tag === "line") {
        return `M${number("x1")} ${number("y1")}L${number("x2")} ${number("y2")}`;
    }
    if (tag === "polyline" || tag === "polygon") {
        const points = (element.getAttribute("points") ?? "").trim();
        if (points === "") {
            return "";
        }
        if (tag === "polygon") {
            return "M" + points + "Z";
        }
        return "M" + points;
    }
    if (tag === "circle" || tag === "ellipse") {
        const x = number("cx");
        const y = number("cy");
        let rx = number("rx");
        let ry = number("ry");
        if (tag === "circle") {
            rx = number("r");
            ry = rx;
        }
        return `M${x - rx} ${y}A${rx} ${ry} 0 1 1 ${x + rx} ${y}A${rx} ${ry} 0 1 1 ${x - rx} ${y}Z`;
    }
    if (tag === "rect") {
        const x = number("x");
        const y = number("y");
        const width = number("width");
        const height = number("height");
        let rx = number("rx") || number("ry");
        let ry = number("ry") || number("rx");
        rx = Math.min(rx, width / 2);
        ry = Math.min(ry, height / 2);
        if (rx === 0) {
            return `M${x} ${y}h${width}v${height}h${-width}Z`;
        }
        const corner = (toX, toY) => `a${rx} ${ry} 0 0 1 ${toX} ${toY}`;
        return `M${x + rx} ${y}h${width - rx * 2}` + corner(rx, ry)
            + `v${height - ry * 2}` + corner(-rx, ry)
            + `h${-(width - rx * 2)}` + corner(-rx, -ry)
            + `v${-(height - ry * 2)}` + corner(rx, -ry) + "Z";
    }
    return "";
}

// [{ points, commands }] for each closed bit of a path, points is a rough polygon of it
function ReadContours(PathKit, shape) {
    const contours = [];
    let contour = null;
    let x = 0;
    let y = 0;

    const curve = (steps, at) => {
        for (let i = 1; i <= steps; i++) {
            contour.points.push(at(i / steps));
        }
    };

    // skia writes round ends as conics, going through svg text turns those into normal curves
    const plain = PathKit.FromSVGString(shape.toSVGString());
    const commands = plain.toCmds();
    plain.delete();

    for (const command of commands) {
        const [verb, ...n] = command;
        if (verb === PathKit.MOVE_VERB) {
            contour = { points: [[n[0], n[1]]], commands: [command] };
            contours.push(contour);
        } else if (verb === PathKit.LINE_VERB) {
            contour.points.push([n[0], n[1]]);
            contour.commands.push(command);
        } else if (verb === PathKit.QUAD_VERB) {
            const [sx, sy] = [x, y];
            curve(8, (t) => {
                const u = 1 - t;
                return [
                    u * u * sx + 2 * u * t * n[0] + t * t * n[2],
                    u * u * sy + 2 * u * t * n[1] + t * t * n[3],
                ];
            });
            contour.commands.push(command);
        } else if (verb === PathKit.CUBIC_VERB) {
            const [sx, sy] = [x, y];
            curve(12, (t) => {
                const u = 1 - t;
                return [
                    u * u * u * sx + 3 * u * u * t * n[0] + 3 * u * t * t * n[2] + t * t * t * n[4],
                    u * u * u * sy + 3 * u * u * t * n[1] + 3 * u * t * t * n[3] + t * t * t * n[5],
                ];
            });
            contour.commands.push(command);
        }
        if (n.length > 0) {
            x = n[n.length - 2];
            y = n[n.length - 1];
        }
    }
    return contours.filter((contour) => contour.commands.length > 1);
}

function Area(points) {
    let area = 0;
    for (let i = 0; i < points.length; i++) {
        const [x1, y1] = points[i];
        const [x2, y2] = points[(i + 1) % points.length];
        area += x1 * y2 - x2 * y1;
    }
    return area / 2;
}

function IsInside(point, points) {
    let inside = false;
    for (let i = 0; i < points.length; i++) {
        const [x1, y1] = points[i];
        const [x2, y2] = points[(i + 1) % points.length];
        if ((y1 > point[1]) !== (y2 > point[1]) && point[0] < (x2 - x1) * (point[1] - y1) / (y2 - y1) + x1) {
            inside = !inside;
        }
    }
    return inside;
}

function Reverse(PathKit, commands) {
    const out = [];
    const ends = commands.map((command) => command.slice(-2));
    out.push([PathKit.MOVE_VERB, ...ends[ends.length - 1]]);
    for (let i = commands.length - 1; i > 0; i--) {
        const [verb, ...n] = commands[i];
        const end = ends[i - 1];
        if (verb === PathKit.LINE_VERB) {
            out.push([verb, ...end]);
        } else if (verb === PathKit.QUAD_VERB) {
            out.push([verb, n[0], n[1], ...end]);
        } else {
            out.push([verb, n[2], n[3], n[0], n[1], ...end]);
        }
    }
    return out;
}

// fonts fill by direction: shapes have to go one way and their holes the other.
// a hole is whatever sits inside an odd number of other contours
function FixDirections(PathKit, contours) {
    for (const contour of contours) {
        let depth = 0;
        for (const other of contours) {
            if (other !== contour && IsInside(contour.points[0], other.points)) {
                depth++;
            }
        }
        const isHole = depth % 2 === 1;
        if ((Area(contour.points) > 0) === isHole) {
            contour.commands = Reverse(PathKit, contour.commands);
        }
    }
    return contours;
}

function ContoursToText(PathKit, contours, height) {
    const letters = {
        [PathKit.MOVE_VERB]: "M",
        [PathKit.LINE_VERB]: "L",
        [PathKit.QUAD_VERB]: "Q",
        [PathKit.CUBIC_VERB]: "C",
    };
    let text = "";
    for (const contour of contours) {
        for (const [verb, ...n] of contour.commands) {
            // fonts have y going up
            const numbers = n.map((value, i) => {
                if (i % 2 === 1) {
                    value = height - value;
                }
                return Math.round(value * 100) / 100;
            });
            text += letters[verb] + numbers.join(" ");
        }
        text += "Z";
    }
    return text;
}

// fonts can't have lines, so each one becomes the shape it draws.
// strokeWidth replaces whatever the svg asks for
export async function SvgToGlyph(svg, strokeWidth = null) {
    const { DOMParser, PathKit } = await LoadTools();
    const root = new DOMParser().parseFromString(svg, "image/svg+xml").documentElement;

    let box = (root.getAttribute("viewBox") || "").trim().split(/[\s,]+/).map(Number);
    if (box.length !== 4) {
        box = [0, 0, parseFloat(root.getAttribute("width")), parseFloat(root.getAttribute("height"))];
    }
    const scale = EM / box[3];
    const shapes = [];

    const walk = (element, parentStyle, parentMatrix) => {
        if (HIDDEN.includes(element.localName)) {
            return;
        }
        const style = ReadStyle(element, parentStyle);
        const matrix = ReadTransform(element.getAttribute("transform") ?? "", parentMatrix);

        const data = ShapeToPath(element);
        if (data !== "") {
            shapes.push(...DrawShape(PathKit, data, style, matrix, strokeWidth));
        }
        for (const child of Array.from(element.childNodes)) {
            if (child.nodeType === 1) {
                walk(child, style, matrix);
            }
        }
    };
    walk(root, START_STYLE, [scale, 0, 0, scale, -box[0] * scale, -box[1] * scale]);

    return {
        path: ContoursToText(PathKit, Combine(PathKit, shapes), EM - DESCENT),
        width: Math.round(box[2] * scale),
    };
}

// white on top of another colour is a gap in the icon. an icon that's all white is just an icon
function Combine(PathKit, shapes) {
    const hasOtherColour = shapes.some((shape) => !WHITE.includes(shape.colour));
    let contours = [];
    for (const shape of shapes) {
        if (!hasOtherColour || !WHITE.includes(shape.colour)) {
            contours.push(...shape.contours);
            continue;
        }
        if (contours.length === 0) {
            continue;
        }
        const drawn = PathKit.FromCmds(contours.flatMap((contour) => contour.commands));
        const gap = PathKit.FromCmds(shape.contours.flatMap((contour) => contour.commands));
        drawn.op(gap, PathKit.PathOp.DIFFERENCE);
        contours = FixDirections(PathKit, ReadContours(PathKit, drawn));
        drawn.delete();
        gap.delete();
    }
    return contours;
}

// the filled in part and the line of a shape, each with its colour
function DrawShape(PathKit, data, style, matrix, strokeWidth) {
    const drawn = [];
    const shape = PathKit.FromSVGString(data);
    if (shape === null) {
        throw new Error("couldn't read the path " + data.slice(0, 60));
    }
    // scaled up first, skia rounds curves more roughly the smaller they are
    shape.transform(matrix[0], matrix[2], matrix[4], matrix[1], matrix[3], matrix[5], 0, 0, 1);

    if (!EMPTY.includes(style["fill"])) {
        const filled = shape.copy();
        filled.setFillType(PathKit.FillType.WINDING);
        if (style["fill-rule"] === "evenodd") {
            filled.setFillType(PathKit.FillType.EVENODD);
        }
        filled.simplify();
        drawn.push({
            colour: style["fill"].toLowerCase(),
            contours: FixDirections(PathKit, ReadContours(PathKit, filled)),
        });
        filled.delete();
    }

    let width = parseFloat(style["stroke-width"]);
    if (strokeWidth !== null) {
        width = strokeWidth;
    }
    if (!EMPTY.includes(style["stroke"]) && width > 0) {
        const scale = Math.sqrt(Math.abs(matrix[0] * matrix[3] - matrix[1] * matrix[2]));
        drawn.push({
            colour: style["stroke"].toLowerCase(),
            contours: DrawLine(PathKit, shape, style, width * scale, scale),
        });
    }
    shape.delete();
    return drawn;
}

// the outline of each line. they're left overlapping, that's fine in a font
// and merging them is what breaks icons
function DrawLine(PathKit, shape, style, width, scale) {
    const joins = { round: PathKit.StrokeJoin.ROUND, bevel: PathKit.StrokeJoin.BEVEL };
    const caps = { round: PathKit.StrokeCap.ROUND, square: PathKit.StrokeCap.SQUARE };

    if (!EMPTY.includes(style["stroke-dasharray"])) {
        const dashes = style["stroke-dasharray"].split(/[\s,]+/).map((dash) => parseFloat(dash) * scale);
        shape.dash(dashes[0], dashes[1] ?? dashes[0], 0);
    }

    const lines = [];
    for (const command of shape.toCmds()) {
        if (command[0] === PathKit.MOVE_VERB) {
            lines.push([]);
        }
        lines[lines.length - 1].push(command);
    }

    const contours = [];
    for (const commands of lines) {
        const line = PathKit.FromCmds(commands);
        line.stroke({
            width,
            miter_limit: parseFloat(style["stroke-miterlimit"]),
            join: joins[style["stroke-linejoin"]] ?? PathKit.StrokeJoin.MITER,
            cap: caps[style["stroke-linecap"]] ?? PathKit.StrokeCap.BUTT,
        });
        const outline = ReadContours(PathKit, line);
        line.delete();

        // closed lines can come out backwards, which would cancel out whatever they overlap
        let area = 0;
        for (const contour of outline) {
            area += Area(contour.points);
        }
        if (area < 0) {
            for (const contour of outline) {
                contour.commands = Reverse(PathKit, contour.commands);
            }
        }
        contours.push(...outline);
    }
    return contours;
}

// icons: { name: { path, width } }, gives back the woff2 and { name: code }
// icons that look the same share a code
export async function BuildIconFont(fontName, icons) {
    const { svg2ttf, wawoff2 } = await LoadTools();
    const codes = {};
    const used = {};
    let next = 0xe000;
    let glyphs = "";

    for (const name in icons) {
        const { path: data, width } = icons[name];
        const key = width + data;
        if (used[key] === undefined) {
            used[key] = next.toString(16);
            glyphs += `<glyph glyph-name="${name}" unicode="&#x${used[key]};" horiz-adv-x="${width}" d="${data}"/>`;
            next++;
        }
        codes[name] = used[key];
    }

    const svg = `<svg xmlns="http://www.w3.org/2000/svg"><defs><font id="${fontName}" horiz-adv-x="${EM}">`
        + `<font-face font-family="${fontName}" units-per-em="${EM}" ascent="${EM - DESCENT}" descent="-${DESCENT}"/>`
        + `<missing-glyph horiz-adv-x="0"/>${glyphs}</font></defs></svg>`;
    // a fixed date, so building the same icons gives the same file
    const ttf = svg2ttf(svg, { ts: 0 });
    const woff2 = await wawoff2.compress(Buffer.from(ttf.buffer));
    return { woff2: Buffer.from(woff2), codes };
}

// selectors gets an icon's name and gives back every way it can be written, shared is one for all of them.
// the font only goes on ::before, a class that happens to start the same shouldn't get it
export function IconFontCss(fontName, file, codes, selectors, shared) {
    const lines = [
        "@layer tirian {",
        `@font-face { font-family: "${fontName}"; src: url("./${file}") format("woff2"); font-display: block; }`,
        `${shared.map((selector) => selector + "::before").join(", ")} { letter-spacing: normal; text-transform: none; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }`,
    ];
    for (const name in codes) {
        const all = selectors(name).map((selector) => selector + "::before");
        lines.push(`${all.join(",")}{content:"\\${codes[name]}";font:1em/1 "${fontName}"}`);
    }
    lines.push("}", "");
    return lines.join("\n");
}
