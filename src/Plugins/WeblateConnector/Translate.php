<?php

namespace Tirian\Plugins\WeblateConnector;

use Tirian\API\Response;
use Tirian\Database\Connection;
use Tirian\Frontend\Assets;
use Tirian\Frontend\View;
use Tirian\Plugins\Memcache\Memcache;
use Tirian\Plugins\Session\Session;
use Tirian\Plugins\Translations\Translations;
use Tirian\Registries\Views;
use Tirian\Routing;
use Tirian\Utils\Utils;

// the /tirian/translate page, weblate and the site side by side in iframes
class Translate
{
    // most pages to try for one message
    private static int $maxPaths = 15;
    // seen pages kept per message, newest first
    private static int $maxSeen = 3;

    // everything the page needs per message: weblate checksum, pages it could be on (best first) and where it comes from
    // paths are shared between messages, so units point at them by index
    public static function PageData(): array
    {
        if (Memcache::IsEnabled()) {
            $code = Memcache::Layer("translate_code_paths_" . Assets::Revision(), function () {
                return self::CodePaths();
            }, 600);
        } else {
            $code = self::CodePaths();
        }
        $seen = self::SeenPaths();

        $paths = [];
        $pathIndexes = [];
        $units = [];

        foreach (Connection::execSimpleSelect("SELECT `Message_ID`, `Checksum` FROM `Tirian_Weblate_Units`") as $row) {
            $id = $row['Message_ID'];

            $candidates = [];
            foreach ($seen[$id] ?? [] as $path) {
                $candidates[] = $path;
            }
            foreach ($code['paths'][$id] ?? [] as $path) {
                $candidates[] = $path;
            }
            $candidates = array_slice(array_values(array_unique($candidates)), 0, self::$maxPaths);

            $indexes = [];
            foreach ($candidates as $path) {
                if (!isset($pathIndexes[$path])) {
                    $pathIndexes[$path] = count($paths);
                    $paths[] = $path;
                }
                $indexes[] = $pathIndexes[$path];
            }

            $units[$id] = [
                "c" => $row['Checksum'],
                "p" => $indexes,
                "l" => $code['locations'][$id] ?? null,
            ];
        }

        return [
            "paths" => $paths,
            "units" => (object)$units,
        ];
    }

    // pages translators have actually seen each message on
    private static function SeenPaths(): array
    {
        $seen = [];
        foreach (Connection::execSimpleSelect("SELECT `Message_ID`, `Path` FROM `Tirian_Weblate_Seen` ORDER BY `Last_Seen` DESC") as $row) {
            $id = $row['Message_ID'];
            // ones from before RecordSeen checked this
            if (Session::SafePath($row['Path']) === null) continue;
            if (!isset($seen[$id])) $seen[$id] = [];
            if (count($seen[$id]) >= self::$maxSeen) continue;
            $seen[$id][] = $row['Path'];
        }
        return $seen;
    }

    // pages worked out from the code: pot references -> page scripts (translate-sources.json from vite) or php views -> routes
    public static function CodePaths(): array
    {
        $references = self::PotReferences();
        $routes = self::RoutePatterns();

        $sources = [];
        $sourcesPath = Utils::GetRootPath() . "/public/dist/.vite/translate-sources.json";
        if (file_exists($sourcesPath)) {
            $sources = json_decode(file_get_contents($sourcesPath), true) ?? [];
        }

        $paths = [];
        $locations = [];

        foreach ($references as $id => $files) {
            $locations[$id] = $files[0] ?? null;

            $patterns = [];
            $everywhere = false;
            $hints = [];

            foreach ($files as $reference) {
                $file = preg_replace('/:\d+$/', '', $reference);
                $line = (int)substr($reference, strlen($file) + 1);

                if (str_starts_with($file, "frontend/")) {
                    foreach (self::EnclosingKeys($file, $line) as $key) {
                        $hints[$key] = true;
                    }
                    foreach ($sources[$file] ?? [] as $bundle) {
                        // index is on every page
                        if ($bundle === "frontend/src/index.js") {
                            $everywhere = true;
                            continue;
                        }
                        foreach ($routes['bundles'][$bundle] ?? [] as $pattern) {
                            $patterns[] = $pattern;
                        }
                    }
                    continue;
                }

                if (str_starts_with($file, "site/Routes/Layouts/") || str_starts_with($file, "site/Routes/Partials/")) {
                    $everywhere = true;
                    continue;
                }

                if (str_starts_with($file, "site/Routes/Views/")) {
                    foreach ($routes['files'][$file] ?? [] as $pattern) {
                        $patterns[] = $pattern;
                    }
                    continue;
                }

                // app/Profiles/Goals.php and app/Rankings.php are mostly used by the pages with the same name
                if (preg_match('#^(?:app|site/DataControllers|site/Routes/Api)/([A-Za-z0-9_]+)#', $file, $match)) {
                    foreach ($routes['sections'][Utils::SnakeCase($match[1])] ?? [] as $pattern) {
                        $patterns[] = $pattern;
                    }
                }
            }

            // hinted values first, like the "badges" in /rankings/badges for a string inside types.badges
            $hinted = [];
            $rest = [];
            foreach (array_unique($patterns) as $pattern) {
                foreach (self::PatternPaths($pattern) as $value => $path) {
                    if (isset($hints[$value])) {
                        $hinted[] = $path;
                    } else {
                        $rest[] = $path;
                    }
                }
            }
            $list = array_merge($hinted, $rest);
            // the page you're already on gets checked first anyway, home is a decent second guess
            if ($everywhere) {
                $list[] = "/";
            }

            $paths[$id] = array_values(array_unique($list));
        }

        return ["paths" => $paths, "locations" => $locations];
    }

    // lingui id => file:line references, from the pot weblate uses
    private static function PotReferences(): array
    {
        $path = Translations::Folder() . "/messages.pot";
        if (!file_exists($path)) return [];

        $references = [];
        $entry = ["files" => [], "msgctxt" => null, "msgid" => null];
        $field = null;

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        // flush the last entry too
        $lines[] = "";

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === "") {
                if ($entry["msgid"] !== null && $entry["msgid"] !== "") {
                    $references[Translations::Id($entry["msgid"], $entry["msgctxt"])] = $entry["files"];
                }
                $entry = ["files" => [], "msgctxt" => null, "msgid" => null];
                $field = null;
                continue;
            }

            if (str_starts_with($line, "#:")) {
                foreach (preg_split('/\s+/', trim(substr($line, 2))) as $file) {
                    if ($file !== "") $entry["files"][] = $file;
                }
                continue;
            }

            if (str_starts_with($line, "#")) continue;

            if (preg_match('/^(msgctxt|msgid|msgstr)\s+"(.*)"$/', $line, $match)) {
                $field = $match[1];
                if ($field !== "msgstr") {
                    $entry[$field] = stripcslashes($match[2]);
                }
                continue;
            }

            if ($field !== null && $field !== "msgstr" && preg_match('/^"(.*)"$/', $line, $match)) {
                $entry[$field] .= stripcslashes($match[1]);
            }
        }

        return $references;
    }

    // route patterns per view file, per page script and per first part of the url, from the router's own list
    private static function RoutePatterns(): array
    {
        $routes = ["files" => [], "bundles" => [], "sections" => []];
        $root = Utils::GetRootPath() . "/";

        $views = [];
        foreach (Routing::Collect() as $route) {
            if ($route["type"] !== "view") continue;
            $pattern = $route["path"];
            // /tirian is tooling
            if (str_starts_with($pattern, "/tirian/")) continue;

            // permission gated pages are admin stuff, not translated and blank for everyone else
            $keys = $route["block"]()->Keys();
            if (in_array("permission", $keys) || in_array("tirianAdmin", $keys)) continue;

            $views[] = [$pattern, $route["target"]];
        }
        // the router's 404 handler, any path that doesn't exist shows it
        if (Views::Has("/*404")) {
            $views[] = ["/404", Views::Get("/*404")];
        }

        foreach ($views as [$pattern, $file]) {
            $files = [$file];
            $code = file_get_contents($file);
            // like an Index.php which only includes the {id}.php next to it
            if (preg_match('/(?:include|require)(?:_once)?\s+__DIR__\s*\.\s*["\']\/([^"\']+)["\']/', $code, $match)) {
                $included = dirname($file) . "/" . $match[1];
                if (file_exists($included)) {
                    $files[] = $included;
                    $code .= file_get_contents($included);
                }
            }

            foreach ($files as $source) {
                $source = Utils::CleanPath($source);
                if (str_starts_with($source, $root)) {
                    $routes["files"][substr($source, strlen($root))][] = $pattern;
                }
            }

            // views that share a script name it
            $script = Views::NameOf($file);
            if (preg_match('/View::(?:Script|Asset)\(\s*["\']([^"\']+)["\']/', $code, $match)) {
                $script = $match[1];
            }
            $routes["bundles"]["frontend/" . Assets::ViewFile($script)][] = $pattern;

            $section = explode("/", trim($pattern, "/"))[0];
            $routes["sections"][$section][] = $pattern;
        }

        return $routes;
    }

    // real paths for a route pattern keyed by the value used, patterns with a parameter get stand-in values
    private static function PatternPaths(string $pattern): array
    {
        if (!str_contains($pattern, "{")) {
            return ["" => self::NormalisePath($pattern)];
        }

        $paths = [];
        foreach (WeblateConnector::Provider()->Examples($pattern) as $value) {
            $path = preg_replace('/\{\w+\*?\}/', $value, $pattern, 1);
            // only one parameter gets filled in
            if (str_contains($path, "{")) continue;
            $paths[$value] = self::NormalisePath($path);
        }
        return $paths;
    }

    // object keys the line sits inside, so a string in `"badges": { ... }` can hint at /rankings/badges
    private static function EnclosingKeys(string $file, int $line): array
    {
        static $files = [];

        if (!isset($files[$file])) {
            $files[$file] = [];
            $path = Utils::GetRootPath() . "/" . $file;
            if (file_exists($path)) {
                $files[$file] = file($path, FILE_IGNORE_NEW_LINES);
            }
        }

        // a stack of open braces, each with the key it was opened for (or null)
        $stack = [];
        $lines = $files[$file];
        for ($i = 0; $i < count($lines) && $i < $line; $i++) {
            $key = null;
            if (preg_match('/^\s*["\']?([A-Za-z0-9_]+)["\']?\s*:\s*\{/', $lines[$i], $match)) {
                $key = $match[1];
            }

            $chars = str_split($lines[$i]);
            foreach ($chars as $char) {
                if ($char === "{") {
                    $stack[] = $key;
                    // only the first brace on the line belongs to the key
                    $key = null;
                }
                if ($char === "}") {
                    array_pop($stack);
                }
            }
        }

        $keys = [];
        foreach ($stack as $key) {
            if ($key !== null) $keys[] = $key;
        }
        return $keys;
    }

    private static function NormalisePath(string $path): string
    {
        if ($path === "/") return $path;
        return rtrim($path, "/");
    }

    // the overlay reports which messages rendered on a page, so the translate page knows where to send you for one
    public static function RecordSeen($path, $ids): Response
    {
        if (!WeblateConnector::TranslateMode()) {
            return new Response(false, "Not in translate mode");
        }
        if (Session::SafePath($path) === null || strlen($path) > 255) {
            return new Response(false, "Bad path");
        }
        if (!is_array($ids)) {
            return new Response(false, "Bad ids");
        }

        $valid = [];
        foreach ($ids as $id) {
            if (!is_string($id)) continue;
            if (!preg_match('/^[A-Za-z0-9_-]{6}$/', $id)) continue;
            $valid[$id] = true;
        }
        $valid = array_slice(array_keys($valid), 0, 2000);

        if (count($valid) === 0) {
            return new Response(true, "");
        }

        // only ids weblate knows about
        $placeholders = implode(", ", array_fill(0, count($valid), "?"));
        Connection::execOperation(
            "INSERT INTO `Tirian_Weblate_Seen` (`Message_ID`, `Path`)
            SELECT `Message_ID`, ? FROM `Tirian_Weblate_Units` WHERE `Message_ID` IN ($placeholders)
            ON DUPLICATE KEY UPDATE `Last_Seen` = CURRENT_TIMESTAMP",
            "s" . str_repeat("s", count($valid)), array_merge([$path], $valid));

        // anyone can call this, so only the ones that get used are kept
        Connection::execOperation(
            "DELETE `Old` FROM `Tirian_Weblate_Seen` `Old`
            JOIN (
                SELECT `Message_ID`, `Path`, ROW_NUMBER() OVER (PARTITION BY `Message_ID` ORDER BY `Last_Seen` DESC) AS `Place`
                FROM `Tirian_Weblate_Seen` WHERE `Message_ID` IN ($placeholders)
            ) `Ranked` ON `Ranked`.`Message_ID` = `Old`.`Message_ID` AND `Ranked`.`Path` = `Old`.`Path`
            WHERE `Ranked`.`Place` > ?",
            str_repeat("s", count($valid)) . "i", array_merge($valid, [self::$maxSeen]));

        return new Response(true, "");
    }
}
