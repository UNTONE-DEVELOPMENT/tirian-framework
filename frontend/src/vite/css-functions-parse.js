// pure parsing helpers for css-functions.js. deliberately imports nothing,
// the postcss parser and the postcss plugin both read the syntax through here
// instead of two implementations that can drift apart.
//
// SYNTAX (it comes from anthera's lumen, that's where the names in the examples are from)
//
// two kinds of definition, distinguished by the leading keyword:
//
//   var --lumen-gradient(angle) {
//       linear-gradient(angle, var(--lumen-accent-1), var(--lumen-accent-2));
//   }
//
//   add --lumen-center(pagewidth) {
//       width: calc(pagewidth + 32px);
//       padding-left: 16px;
//       padding-right: 16px;
//   }
//
// a "var" function has a single expression body and resolves to one value.
// an "add" function (a mixin) has a declaration-block body and expands into
// several sibling declarations at the call site.
//
// call sites:
//
//   background: var(--lumen-gradient(90deg));
//   add: --lumen-center(var(--page-width));
//   add: --lumen-center(720px), --lumen-elevate(2);
//
// the bare form "add --lumen-center(720px);" is also accepted; the parser
// normalises it to the "add:" form before postcss ever sees it.

// how many times a value is allowed to expand into another call before we
// assume it is cyclic and bail out.
export const MAX_DEPTH = 24;

// ---------------------------------------------------------------------------
// low level scanning
// ---------------------------------------------------------------------------

// walks forward from an opening bracket and returns the index of its matching
// close, honouring nesting, quoted strings and css comments. returns -1 when
// the brackets never balance.
function matchBracket(text, openIdx) {
    const open = text[openIdx];
    const close = open === '(' ? ')' : '}';
    let depth = 0;
    let quote = null;

    for (let i = openIdx; i < text.length; i++) {
        const ch = text[i];

        if (quote) {
            if (ch === '\\') { i++; continue; }
            if (ch === quote) quote = null;
            continue;
        }
        if (ch === '"' || ch === "'") { quote = ch; continue; }
        if (ch === '/' && text[i + 1] === '*') {
            const end = text.indexOf('*/', i + 2);
            i = end === -1 ? text.length : end + 1;
            continue;
        }

        if (ch === open) depth++;
        else if (ch === close && --depth === 0) return i;
    }
    return -1;
}

// splits on a separator that appears at nesting depth zero, so commas inside
// nested calls survive: "in srgb, var(--a) 50%, transparent" keeps its own
// commas when it is passed as a single argument elsewhere.
function splitTop(str, sep) {
    const parts = [];
    let depth = 0;
    let quote = null;
    let current = '';

    for (let i = 0; i < str.length; i++) {
        const ch = str[i];

        if (quote) {
            current += ch;
            if (ch === '\\' && i + 1 < str.length) { current += str[++i]; continue; }
            if (ch === quote) quote = null;
            continue;
        }
        if (ch === '"' || ch === "'") { quote = ch; current += ch; continue; }
        if (ch === '/' && str[i + 1] === '*') {
            const end = str.indexOf('*/', i + 2);
            i = end === -1 ? str.length : end + 1;
            continue;
        }

        if (ch === '(' || ch === '[') depth++;
        else if (ch === ')' || ch === ']') depth--;

        if (ch === sep && depth <= 0) {
            parts.push(current);
            current = '';
            continue;
        }
        current += ch;
    }
    parts.push(current);

    return parts.map((s) => s.trim()).filter((s) => s.length > 0);
}

function splitArgs(str) {
    return splitTop(str, ',');
}

function escapeRe(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

// ---------------------------------------------------------------------------
// parameter substitution
// ---------------------------------------------------------------------------

// substitutes every parameter in ONE pass. doing them one at a time is unsafe:
// if the argument supplied for `a` happens to contain the text of parameter
// `b`, a later pass would substitute inside it. a single alternation regex
// never re-scans text it has already written.
//
// the boundaries are (?<![\w-]) / (?![\w-]) rather than \b because css idents
// contain hyphens — plain \b would let a parameter named `width` match inside
// `--page-width`, which would be quietly catastrophic.
function applyParams(text, params, args) {
    if (!params.length) return text;

    const values = new Map();
    params.forEach((param, i) => {
        values.set(param, args[i] !== undefined ? args[i] : '');
    });

    const alternation = params
        .slice()
        .sort((a, b) => b.length - a.length)
        .map(escapeRe)
        .join('|');

    const re = new RegExp(`(?<![\\w-])(?:${alternation})(?![\\w-])`, 'g');
    return text.replace(re, (match) => values.get(match));
}

// ---------------------------------------------------------------------------
// definition extraction
// ---------------------------------------------------------------------------

// matches the header of a definition: the keyword, the name, and the opening
// paren of the parameter list. the leading guard stops `var` being picked up
// out of the middle of an ident, and requiring whitespace after the keyword
// means an ordinary `var(--x)` call can never match.
//
// comments are matched first, so one that's commented out isn't picked up.
const DEF_HEADER_RE = /\/\*[\s\S]*?(?:\*\/|$)|(?:^|[\s;{}])(var|add)\s+(--[\w-]+)\s*\(/g;

// splits an "add" body into declarations. splitting on the FIRST colon of each
// chunk keeps values that contain colons intact (url(data:...), for instance).
function parseMixinBody(body) {
    return splitTop(body, ';')
        .map((chunk) => {
            const colon = chunk.indexOf(':');
            if (colon === -1) return null;
            return {
                prop: chunk.slice(0, colon).trim(),
                value: chunk.slice(colon + 1).trim(),
            };
        })
        .filter(Boolean);
}

// pulls every definition out of raw css text and returns the source with those
// definitions removed. postcss cannot parse the definition syntax at all, so
// this has to happen on the raw text before the stylesheet is ever parsed.
export function extractDefinitions(css) {
    const functions = new Map();
    let out = '';
    let cursor = 0;

    DEF_HEADER_RE.lastIndex = 0;
    let match;

    while ((match = DEF_HEADER_RE.exec(css)) !== null) {
        const [full, kind, name] = match;
        if (kind === undefined) continue; // a comment
        // the guard character at the start of the match is part of the
        // surrounding source and must be preserved.
        const headerStart = match.index + (full.length - (full.trimStart().length));
        const parenOpen = match.index + full.length - 1;

        const parenClose = matchBracket(css, parenOpen);
        if (parenClose === -1) continue;

        // a definition has a brace block after the parameter list. anything
        // else (notably the bare call form `add --name(720px);`) is not a
        // definition and must be left alone.
        let i = parenClose + 1;
        while (i < css.length && /\s/.test(css[i])) i++;
        if (css[i] !== '{') continue;

        const braceClose = matchBracket(css, i);
        if (braceClose === -1) continue;

        const params = splitArgs(css.slice(parenOpen + 1, parenClose));
        const body = css.slice(i + 1, braceClose).trim();

        if (kind === 'add') {
            functions.set(name, { kind: 'add', params, decls: parseMixinBody(body) });
        } else {
            functions.set(name, { kind: 'var', params, body: body.replace(/;\s*$/, '') });
        }

        // consume a trailing semicolon so the stripped output does not end up
        // with a stray `;` floating at the top level.
        let after = braceClose + 1;
        if (css[after] === ';') after++;

        // the line breaks stay, so errors still point at the right line
        out += css.slice(cursor, headerStart) + css.slice(headerStart, after).replace(/[^\n]/g, '');
        cursor = after;
        DEF_HEADER_RE.lastIndex = after;
    }

    out += css.slice(cursor);
    return { css: out, functions };
}

// ---------------------------------------------------------------------------
// call site parsing and expansion
// ---------------------------------------------------------------------------

// parses a single "--name(args)" call, requiring it to consume the whole
// string. returns null when the text is not a call.
function parseCall(str) {
    const s = str.trim();
    const head = /^(--[\w-]+)\s*\(/.exec(s);
    if (!head) return null;

    const open = head[0].length - 1;
    const close = matchBracket(s, open);
    if (close === -1 || s.slice(close + 1).trim() !== '') return null;

    return { name: head[1], argsRaw: s.slice(open + 1, close) };
}

// resolves every `var(--name(...))` call in a value. recurses into arguments
// and into the substituted body, so functions can be composed.
export function expandValue(value, functions, onWarn, depth = 0) {
    if (typeof value !== 'string' || value.indexOf('(') === -1) return value;

    if (depth > MAX_DEPTH) {
        onWarn(`tirian: gave up expanding "${value}" after ${MAX_DEPTH} levels — the functions are probably cyclic`);
        return value;
    }

    let out = '';
    let i = 0;

    while (i < value.length) {
        if (!value.startsWith('var(', i)) {
            out += value[i++];
            continue;
        }

        const outerOpen = i + 3;
        const outerClose = matchBracket(value, outerOpen);
        if (outerClose === -1) { out += value[i++]; continue; }

        const inner = value.slice(outerOpen + 1, outerClose);
        const call = parseCall(inner);

        if (call) {
            const fn = functions.get(call.name);

            if (!fn) {
                onWarn(`tirian: unknown function ${call.name}() — is it defined in a css file in frontend/src?`);
                out += value.slice(i, outerClose + 1);
            } else if (fn.kind !== 'var') {
                onWarn(`tirian: ${call.name}() is defined with "add" (a mixin) but is being called as a value — use "add: ${call.name}(...)" instead`);
                out += value.slice(i, outerClose + 1);
            } else {
                const args = splitArgs(call.argsRaw)
                    .map((arg) => expandValue(arg, functions, onWarn, depth + 1));
                const body = applyParams(fn.body, fn.params, args);
                out += expandValue(body, functions, onWarn, depth + 1);
            }

            i = outerClose + 1;
            continue;
        }

        // an ordinary var(...) — keep it, but a fallback argument can still
        // contain one of our calls, so recurse into the contents.
        out += `var(${expandValue(inner, functions, onWarn, depth + 1)})`;
        i = outerClose + 1;
    }

    return out;
}

// expands the value of an `add:` declaration into a flat list of resolved
// { prop, value } pairs. supports several comma-separated mixin calls.
export function expandMixinCall(rawValue, functions, onWarn) {
    const decls = [];

    for (const part of splitTop(rawValue, ',')) {
        const call = parseCall(part);
        if (!call) {
            onWarn(`tirian: could not read "${part}" as a mixin call — expected --name(args)`);
            continue;
        }

        const fn = functions.get(call.name);
        if (!fn) {
            onWarn(`tirian: unknown mixin ${call.name}() — is it defined in a css file in frontend/src?`);
            continue;
        }
        if (fn.kind !== 'add') {
            onWarn(`tirian: ${call.name}() is defined with "var" (a value function) and cannot be used with "add:" — call it as var(${call.name}(...))`);
            continue;
        }

        const args = splitArgs(call.argsRaw)
            .map((arg) => expandValue(arg, functions, onWarn));

        for (const decl of fn.decls) {
            decls.push({
                prop: applyParams(decl.prop, fn.params, args),
                value: expandValue(applyParams(decl.value, fn.params, args), functions, onWarn),
            });
        }
    }

    return decls;
}

// rewrites the bare `add --name(...);` call form into `add: --name(...);` so
// that postcss can parse it as an ordinary declaration. run this only AFTER
// definitions have been stripped, otherwise it would mangle `add --name(...) {`
// definition headers.
export function normaliseMixinCalls(css) {
    return css.replace(/(^|[\s;{}])add[ \t]+(--[\w-]+\s*\()/g, (m, pre, rest) => `${pre}add: ${rest}`);
}
