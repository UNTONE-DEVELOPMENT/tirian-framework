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

    // options: react (bool), svelte (bool)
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
            "composer.json" => self::ComposerJson($name),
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
            "frontend" => [
                "react" => $options["react"],
                "svelte" => $options["svelte"],
            ],
        ];
    }

    // always the released framework, a local checkout gets linked in after install
    private static function ComposerJson($name)
    {
        $data = [
            "name" => "site/" . self::Slug($name),
            "repositories" => [
                ["type" => "vcs", "url" => LocalFramework::$repository],
            ],
            "require" => ["tirian/framework" => LocalFramework::$constraint],
        ];

        // app/ is the site's own code, site/ is what tirian reads
        $data["autoload"] = ["psr-4" => ["App\\" => "app/", "Site\\" => "site/"]];
        // lock for the oldest php the framework supports, so a lock made on a newer php still installs on the server
        $data["config"] = ["platform" => ["php" => "8.2"]];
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
                // the framework's frontend is a workspace too, see harmony install
                "tirian" => "workspace:*",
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
        if ($options["svelte"]) {
            $data["dependencies"]["svelte"] = "^5.46.4";
            $data["devDependencies"]["@sveltejs/vite-plugin-svelte"] = "^7.0.0";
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
