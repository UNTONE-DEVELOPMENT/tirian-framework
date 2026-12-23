<?php

namespace Tirian\Plugins\Translations;

// debug language: swaps the words in an icu message, leaves placeholders, plural keys and tags alone
// same as frontend/src/translations/scramble.js
class Scramble
{
    const WORDS = ["test1", "test2", "test3", "test4"];

    static function Message($message)
    {
        $i = 0;
        return self::Text($message, $i, false);
    }

    // plain text up to the end, or up to the closing } when inside a plural/select option
    private static function Text($message, &$i, $nested)
    {
        $out = "";
        $text = "";
        while ($i < strlen($message)) {
            $char = $message[$i];
            if ($char == "}" && $nested) {
                break;
            }
            if ($char == "{") {
                $out .= self::Words($text);
                $text = "";
                $out .= self::Argument($message, $i);
                continue;
            }
            $text .= $char;
            $i++;
        }
        return $out . self::Words($text);
    }

    // {name}, {name, number} or {name, plural, one {...} other {...}}
    private static function Argument($message, &$i)
    {
        $start = $i;
        // the name, then the type
        for ($part = 0; $part < 2; $part++) {
            $i++;
            while ($i < strlen($message) && $message[$i] != "," && $message[$i] != "}") {
                $i++;
            }
            if ($i >= strlen($message) || $message[$i] == "}") {
                $i++;
                return substr($message, $start, $i - $start);
            }
        }

        // options, each key followed by a {message}
        $i++;
        $out = substr($message, $start, $i - $start);
        while ($i < strlen($message) && $message[$i] != "}") {
            if ($message[$i] == "{") {
                $i++;
                $out .= "{" . self::Text($message, $i, true) . "}";
                $i++;
                continue;
            }
            $out .= $message[$i];
            $i++;
        }
        $i++;
        return $out . "}";
    }

    private static function Words($text)
    {
        return preg_replace_callback('/[a-zA-Z]+/', function ($match) {
            $word = $match[0];
            $hash = 0;
            foreach (str_split(strtolower($word)) as $letter) {
                $hash = ($hash * 31 + ord($letter)) % 2147483647;
            }
            $replacement = self::WORDS[$hash % count(self::WORDS)];

            if (strtoupper($word) === $word && strlen($word) > 1) {
                return strtoupper($replacement);
            }
            if (ctype_upper($word[0])) {
                return ucfirst($replacement);
            }
            return $replacement;
        }, $text);
    }
}
