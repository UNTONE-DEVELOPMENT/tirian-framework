<?php

namespace Tirian\Plugins\Translations;

use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

// po files into {id: message} json in storage/translations
class Catalogs
{
    private static function CompiledPath($name, $locale)
    {
        $folder = Utils::GetStoragePath() . "/translations";
        if ($name != "") {
            $folder .= "/" . $name;
        }
        return $folder . "/" . $locale . ".json";
    }

    static function Read($name, $locale)
    {
        $file = self::CompiledPath($name, $locale);
        if (!file_exists($file)) {
            return [];
        }
        return json_decode(file_get_contents($file), true) ?? [];
    }

    // the po folder and every folder in it. returns message counts, like ["de" => 120, "medal-solutions/de" => 40]
    static function Compile()
    {
        $folder = Translations::Folder();
        if (!is_dir($folder)) {
            return [];
        }

        $names = [""];
        foreach (scandir($folder) as $item) {
            if (!str_starts_with($item, ".") && is_dir($folder . "/" . $item)) {
                $names[] = $item;
            }
        }

        $counts = [];
        foreach ($names as $name) {
            foreach (Translations::Languages() as $language) {
                $locale = $language["Code"];
                $key = ltrim($name . "/" . $locale, "/");
                $file = $folder . "/" . $key . ".po";
                if ($locale == Translations::SOURCE || !file_exists($file)) {
                    continue;
                }

                $messages = self::ParsePo($file);
                self::Write(self::CompiledPath($name, $locale), $messages);
                $counts[$key] = count($messages);
            }
        }
        return $counts;
    }

    // renamed at the end, so a request never reads half a file
    private static function Write($file, $messages)
    {
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        $json = json_encode((object)$messages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $temp = $file . "." . getmypid() . ".tmp";
        file_put_contents($temp, $json);
        rename($temp, $file);
    }

    // moves the po folder to the newest commit, leaves it alone if that would overwrite local changes
    static function Pull()
    {
        $folder = Translations::Folder();
        // without its own .git these commands would move the whole site
        if (!file_exists($folder . "/.git")) {
            return "$folder isn't a git checkout, using the files in it";
        }

        $result = Shell::Capture("git fetch -q origin " . escapeshellarg(Translations::Branch()), $folder);
        if ($result[0] != 0) {
            return "fetch failed, using the files that are there: " . $result[1];
        }
        $result = Shell::Capture("git checkout -q --detach FETCH_HEAD", $folder);
        if ($result[0] != 0) {
            return "checkout failed, using the files that are there: " . $result[1];
        }
        return "translations at " . Shell::Capture("git rev-parse --short HEAD", $folder)[1];
    }

    // only what's translated and not fuzzy, by lingui id
    private static function ParsePo($file)
    {
        $messages = [];
        $entry = self::EmptyEntry();
        $field = null;

        foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
            $line = trim($line);

            if ($line == "") {
                self::AddEntry($messages, $entry);
                $entry = self::EmptyEntry();
                $field = null;
                continue;
            }
            if (str_starts_with($line, "#,") && str_contains($line, "fuzzy")) {
                $entry["fuzzy"] = true;
                continue;
            }
            // comments, references and obsolete #~ entries
            if (str_starts_with($line, "#")) {
                continue;
            }

            if (preg_match('/^(msgctxt|msgid|msgstr)\s+"(.*)"$/', $line, $match)) {
                $field = $match[1];
                $entry[$field] = stripcslashes($match[2]);
                continue;
            }
            // the string goes on
            if ($field !== null && preg_match('/^"(.*)"$/', $line, $match)) {
                $entry[$field] .= stripcslashes($match[1]);
            }
        }
        self::AddEntry($messages, $entry);
        return $messages;
    }

    private static function EmptyEntry()
    {
        return ["msgctxt" => null, "msgid" => "", "msgstr" => "", "fuzzy" => false];
    }

    private static function AddEntry(&$messages, $entry)
    {
        // the header has an empty msgid
        if ($entry["fuzzy"] || $entry["msgid"] === "" || $entry["msgstr"] === "") {
            return;
        }
        $messages[Translations::Id($entry["msgid"], $entry["msgctxt"])] = $entry["msgstr"];
    }
}
