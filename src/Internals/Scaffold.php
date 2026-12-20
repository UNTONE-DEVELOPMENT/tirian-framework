<?php

namespace Tirian\Internals;

use RuntimeException;

// writes a new site from tirian-framework/scaffold
class Scaffold
{
    static function Folder()
    {
        return dirname(__DIR__, 2) . "/scaffold";
    }

    // options: react (bool), framework (path to a local tirian-framework or "")
    // returns the files that were written
    static function Create($target, $name, $options)
    {
        $written = [];
        $replace = [
            "__NAME__" => $name,
            "__SLUG__" => self::Slug($name),
        ];

        foreach (self::Files(self::Folder()) as $relative) {
            // dot folders are stored without the dot in the template, e.g. github/ becomes .github/
            $output = $relative;
            if (str_starts_with($output, "github/")) {
                $output = "." . $output;
            }
            $to = $target . "/" . $output;
            if (file_exists($to)) {
                continue;
            }

            $folder = dirname($to);
            if (!is_dir($folder)) {
                mkdir($folder, 0775, true);
            }
            $text = file_get_contents(self::Folder() . "/" . $relative);
            file_put_contents($to, strtr($text, $replace));
            chmod($to, fileperms(self::Folder() . "/" . $relative) & 0777 | 0200);
            // ./harmony has to run even when the template lost its exec bit (zips, windows checkouts)
            if ($output == "harmony") {
                chmod($to, 0755);
            }
            $written[] = $output;
        }

        $generated = [
            "tirian.json" => self::TirianJson($name, $options),
            "composer.json" => self::ComposerJson($target, $name, $options),
            "frontend/package.json" => self::PackageJson($options),
        ];
        foreach ($generated as $relative => $data) {
            if (file_exists($target . "/" . $relative)) {
                continue;
            }
            file_put_contents($target . "/" . $relative, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            $written[] = $relative;
        }

        if (!file_exists($target . "/.env")) {
            $env = file_get_contents(self::Folder() . "/.env.example");
            $env = str_replace("DEV=false", "DEV=true", $env);
            file_put_contents($target . "/.env", $env);
            $written[] = ".env";
        }

        return $written;
    }

    // relative, so the site still finds the framework when both folders move or get cloned elsewhere
    static function RelativePath($from, $to)
    {
        $fromParts = explode("/", trim($from, "/"));
        $toParts = explode("/", trim($to, "/"));

        while (count($fromParts) > 0 && count($toParts) > 0 && $fromParts[0] == $toParts[0]) {
            array_shift($fromParts);
            array_shift($toParts);
        }

        $parts = [];
        foreach ($fromParts as $part) {
            $parts[] = "..";
        }
        foreach ($toParts as $part) {
            $parts[] = $part;
        }
        return implode("/", $parts);
    }

    static function Slug($name)
    {
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', "-", $name));
        $slug = trim($slug, "-");
        if ($slug == "") {
            $slug = "site";
        }
        return $slug;
    }

    private static function TirianJson($name, $options)
    {
        return [
            "name" => $name,
            "frontend" => ["react" => $options["react"]],
        ];
    }

    private static function ComposerJson($target, $name, $options)
    {
        $data = [
            "name" => "site/" . self::Slug($name),
        ];

        if ($options["framework"] != "") {
            $data["repositories"] = [
                // reference none makes composer re-read the framework's composer.json on every update
                ["type" => "path", "url" => self::RelativePath($target, $options["framework"]), "options" => ["reference" => "none"]],
            ];
            $data["require"] = ["tirian/framework" => "@dev"];
        } else {
            $data["require"] = ["tirian/framework" => "*"];
        }

        $data["autoload"] = ["psr-4" => ["App\\" => "src/"]];
        return $data;
    }

    private static function PackageJson($options)
    {
        $data = [
            "name" => "frontend",
            "version" => "1.0.0",
            "private" => true,
            "type" => "module",
            "scripts" => [
                "dev" => "vite",
                "build" => "vite build",
            ],
            "dependencies" => [
                "tirian" => "file:../vendor/tirian/framework/frontend",
            ],
            "devDependencies" => [
                "vite" => "^8.4.4",
            ],
        ];

        if ($options["react"]) {
            $data["dependencies"]["react"] = "^19.0.0";
            $data["dependencies"]["react-dom"] = "^19.0.0";
            $data["devDependencies"]["@vitejs/plugin-react"] = "^5.0.0";
        }
        return $data;
    }

    // relative paths of every file below $folder
    private static function Files($folder, $prefix = "")
    {
        $files = [];
        $items = scandir($folder);
        sort($items);
        foreach ($items as $item) {
            if ($item == "." || $item == "..") {
                continue;
            }
            if (is_dir($folder . "/" . $item)) {
                $files = array_merge($files, self::Files($folder . "/" . $item, $prefix . $item . "/"));
            } else {
                $files[] = $prefix . $item;
            }
        }
        return $files;
    }
}
