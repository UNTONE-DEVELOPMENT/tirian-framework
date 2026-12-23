// debug language: swaps the words in an icu message, leaves placeholders, plural keys and tags alone
// same as Scramble.php
const WORDS = ["test1", "test2", "test3", "test4"];

export function Scramble(message) {
    return ScrambleText(message, { i: 0 }, false);
}

// plain text up to the end, or up to the closing } when inside a plural/select option
function ScrambleText(message, state, nested) {
    let out = "";
    let text = "";
    while (state.i < message.length) {
        const char = message[state.i];
        if (char === "}" && nested) {
            break;
        }
        if (char === "{") {
            out += ScrambleWords(text);
            text = "";
            out += ScrambleArgument(message, state);
            continue;
        }
        text += char;
        state.i++;
    }
    return out + ScrambleWords(text);
}

function SkipToSeparator(message, state) {
    while (state.i < message.length && message[state.i] !== "," && message[state.i] !== "}") {
        state.i++;
    }
}

// {name}, {name, number} or {name, plural, one {...} other {...}}
function ScrambleArgument(message, state) {
    const start = state.i;
    // the name, then the type
    for (let part = 0; part < 2; part++) {
        state.i++;
        SkipToSeparator(message, state);
        if (state.i >= message.length || message[state.i] === "}") {
            state.i++;
            return message.slice(start, state.i);
        }
    }

    // options, each key followed by a {message}
    state.i++;
    let out = message.slice(start, state.i);
    while (state.i < message.length && message[state.i] !== "}") {
        if (message[state.i] === "{") {
            state.i++;
            out += "{" + ScrambleText(message, state, true) + "}";
            state.i++;
            continue;
        }
        out += message[state.i];
        state.i++;
    }
    state.i++;
    return out + "}";
}

function ScrambleWords(text) {
    return text.replace(/[a-zA-Z]+/g, (word) => {
        let hash = 0;
        for (let c = 0; c < word.length; c++) {
            hash = (hash * 31 + word[c].toLowerCase().charCodeAt(0)) % 2147483647;
        }
        const replacement = WORDS[hash % WORDS.length];

        if (word.toUpperCase() === word && word.length > 1) {
            return replacement.toUpperCase();
        }
        if (word[0] !== word[0].toLowerCase()) {
            return replacement[0].toUpperCase() + replacement.slice(1);
        }
        return replacement;
    });
}
