// pulls tr("...") and trText("...") out of php files for lingui
// tr(message, values, context, tags) - message and context have to be plain strings
const CALL = /(?<![\w$>:\\])(?<!function\s+)(trText|tr)\s*\(/g;
const PARAMETERS = ["message", "values", "context", "tags"];
const ESCAPES = { n: "\n", t: "\t", r: "\r", "\"": "\"", "\\": "\\", "$": "$" };

function LineAt(code, index) {
    return code.slice(0, index).split("\n").length;
}

function SkipSpace(code, i) {
    while (i < code.length && /\s/.test(code[i])) {
        i++;
    }
    return i;
}

// { value, end } for a plain string at i, null for anything php would still have to work out
function ReadString(code, i) {
    const quote = code[i];
    if (quote !== "\"" && quote !== "'") {
        return null;
    }

    let value = "";
    i++;
    while (i < code.length && code[i] !== quote) {
        const next = code[i + 1];
        if (code[i] !== "\\") {
            // "$name", "{$name}" and "${name}"
            if (quote === "\"" && code[i] === "$" && /[a-zA-Z_{]/.test(next)) {
                return null;
            }
            value += code[i];
            i++;
            continue;
        }

        if (quote === "'") {
            if (next === "'" || next === "\\") {
                value += next;
            } else {
                value += "\\" + next;
            }
        } else if (ESCAPES[next] !== undefined) {
            value += ESCAPES[next];
        } else if (/[0-7xuvef]/.test(next)) {
            // \u{...} and friends, put the character itself in the string instead
            return null;
        } else {
            value += "\\" + next;
        }
        i += 2;
    }
    return { value, end: i + 1 };
}

// where the argument at i ends, at the , or ) after it
function SkipArgument(code, i) {
    let depth = 0;
    while (i < code.length) {
        const char = code[i];
        if (char === "\"" || char === "'") {
            i++;
            while (i < code.length && code[i] !== char) {
                if (code[i] === "\\") {
                    i++;
                }
                i++;
            }
        } else if ("([{".includes(char)) {
            depth++;
        } else if (depth === 0 && ",)".includes(char)) {
            return i;
        } else if (")]}".includes(char)) {
            depth--;
        }
        i++;
    }
    return i;
}

// name => { value } for plain strings, { value: null } for everything else
function ReadArguments(code, i) {
    const found = {};
    for (let index = 0; index < PARAMETERS.length; index++) {
        i = SkipSpace(code, i);
        if (i >= code.length || code[i] === ")") {
            break;
        }

        let name = PARAMETERS[index];
        const named = /^(message|values|context|tags)\s*:(?!:)\s*/.exec(code.slice(i, i + 50));
        if (named !== null) {
            name = named[1];
            i += named[0].length;
        }

        const end = SkipArgument(code, i);
        const text = ReadString(code, i);
        // "a" . "b" starts with a string but isn't only one
        if (text !== null && SkipSpace(code, text.end) === end) {
            found[name] = { value: text.value };
        } else if (code.slice(i, end).trim() !== "null") {
            found[name] = { value: null };
        }
        if (code[end] !== ",") {
            break;
        }
        i = end + 1;
    }
    return found;
}

export function CreatePhpExtractor(generateMessageId) {
    return {
        match(filename) {
            return filename.endsWith(".php");
        },
        extract(filename, code, onMessageExtracted) {
            for (const match of code.matchAll(CALL)) {
                const line = LineAt(code, match.index);
                const { message, context } = ReadArguments(code, match.index + match[0].length);

                if (message === undefined || message.value === null) {
                    console.warn(`${filename}:${line} left out, the message of ${match[1]}() has to be a plain string`);
                    continue;
                }
                if (context !== undefined && context.value === null) {
                    console.warn(`${filename}:${line} left out, the context of ${match[1]}() has to be a plain string`);
                    continue;
                }

                onMessageExtracted({
                    id: generateMessageId(message.value, context?.value),
                    message: message.value,
                    context: context?.value,
                    origin: [filename, line],
                });
            }
        }
    };
}
