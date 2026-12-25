<?php

namespace Tirian\Plugins\WeblateConnector;

use Tirian\Config\FrameworkConfig;
use Tirian\Plugins\Translations\Translations;
use Tirian\Utils\Utils;

// text from the database as the source strings of its own weblate component.
// weblate commits it and msgmerges the po files, Tirian.UpdateTranslations pulls them back and Translations::Lookup reads them
class Sources
{
    // $strings is a list of [context, comment, text]
    // context keeps each string tied to its thing, so an edited one leaves the old translation as fuzzy instead of dropping it
    public static function BuildPot(array $strings): string
    {
        $pot = "msgid \"\"\n";
        $pot .= "msgstr \"\"\n";
        $pot .= "\"MIME-Version: 1.0\\n\"\n";
        $pot .= "\"Content-Type: text/plain; charset=utf-8\\n\"\n";
        $pot .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";

        foreach ($strings as [$context, $comment, $text]) {
            // the same as Translations::Lookup does, so the ids line up
            $text = Translations::Normalise($text);
            // an empty msgid would clash with the header
            if ($text === "") continue;

            $pot .= "\n";
            // shows up in weblate so translators know what it is
            $pot .= "#. " . str_replace(["\r", "\n"], " ", $comment) . "\n";
            $pot .= "msgctxt " . self::PoString($context) . "\n";
            $pot .= "msgid " . self::PoString($text) . "\n";
            $pot .= "msgstr \"\"\n";
        }

        return $pot;
    }

    // a po string, split on newlines like gettext does
    private static function PoString(string $text): string
    {
        $lines = explode("\n", $text);
        $parts = [];

        foreach ($lines as $i => $line) {
            $line = str_replace(["\\", "\"", "\r", "\t"], ["\\\\", "\\\"", "\\r", "\\t"], $line);
            if ($i < count($lines) - 1) {
                $line .= "\\n";
            }
            if ($line !== "") {
                $parts[] = "\"" . $line . "\"";
            }
        }

        if (count($parts) === 0) {
            return "\"\"";
        }
        if (count($parts) === 1) {
            return $parts[0];
        }
        return "\"\"\n" . implode("\n", $parts);
    }

    // uploads the pot as weblate's source strings, skips it if nothing changed since the last upload
    // $folder is the folder next to the po files, $strings returns the list BuildPot takes
    public static function Push(string $component, string $folder, callable $strings): string
    {
        if (!FrameworkConfig::Get("WEBLATE_PUSH_SOURCES")) {
            return "WEBLATE_PUSH_SOURCES isn't set, skipping (prod only)";
        }
        $token = WeblateApi::Token();
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $folder)) {
            throw new \Exception("'$folder' can't be a folder next to the po files");
        }

        $list = $strings();
        // an empty database would wipe every translation on weblate
        if (count($list) == 0) {
            return "nothing to upload for $folder, skipping";
        }

        $pot = self::BuildPot($list);
        $hash = hash("sha256", $pot);

        $dir = Utils::GetStoragePath() . "/weblate";
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $hashPath = $dir . "/" . $folder . ".sha256";

        if (file_exists($hashPath) && trim(file_get_contents($hashPath)) === $hash) {
            return "no changes in $folder since the last upload";
        }

        $path = "/api/translations/" . rawurlencode(WeblateApi::Project()) . "/" . rawurlencode($component) . "/" . Translations::SOURCE . "/file/";
        [$status, $response, $error] = WeblateApi::Request($path, $token, [
            "file" => new \CURLStringFile($pot, "messages.pot", "text/x-gettext-translation"),
            "method" => "source",
        ]);

        if ($response === false || $status < 200 || $status >= 300) {
            throw new \Exception("weblate source upload failed ($status): " . ($response === false ? $error : $response));
        }

        // only remembered once weblate took it, so a failed upload gets retried next run
        file_put_contents($hashPath, $hash);

        return "uploaded $folder to weblate: " . $response;
    }
}
