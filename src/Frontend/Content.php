<?php

namespace Tirian\Frontend;

use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use Tirian\Registries\Views;
use Tirian\Utils\Utils;

// folders of non-php files, each file is a page rendered by one wrapper view
class Content
{
    // the file being rendered, for the wrapper view
    static $text = "";
    static $file = "";
    static $path = "";
    static $meta = [];

    // [folder, view, prefix]
    private static $mounts = [];
    private static $pages = null;

    // folder is relative to the site root, view is a view name like *document
    static function Mount($folder, $view, $prefix = "/")
    {
        $path = Utils::GetRootPath() . "/" . trim($folder, "/");
        if (!is_dir($path)) {
            throw new RuntimeException("ContentView folder $folder does not exist");
        }

        $prefix = "/" . trim($prefix, "/");
        self::$mounts[] = [$path, $view, $prefix];
        self::$pages = null;
    }

    static function Mounts()
    {
        return self::$mounts;
    }

    // the wrapper view's file, from its name like *document
    static function ViewFile($view)
    {
        $key = "/" . trim($view, "/");
        if (!Views::Has($key)) {
            throw new RuntimeException("ContentView view '$view' not found, expected app/views/" . trim($view, "/") . ".php");
        }
        return Views::Get($key);
    }

    // route => [file, view, meta], every file of every mount
    static function All()
    {
        if (self::$pages !== null) {
            return self::$pages;
        }

        $pages = [];
        foreach (self::$mounts as $mount) {
            foreach (self::Files($mount[0]) as $file) {
                $path = self::RouteFor($mount[0], $mount[2], $file);
                if (isset($pages[$path])) {
                    throw new RuntimeException("Two content files want the route $path: " . $pages[$path]["file"] . " and $file");
                }
                $pages[$path] = [
                    "file" => $file,
                    "view" => $mount[1],
                    "meta" => self::Split(file_get_contents($file), $file)[0],
                ];
            }
        }

        self::$pages = $pages;
        return $pages;
    }

    // pages below a prefix for navigation: path, file, title, order and meta, sorted by order then path
    static function Pages($prefix = "/")
    {
        $prefix = "/" . trim($prefix, "/");
        $list = [];

        foreach (self::All() as $path => $page) {
            if ($prefix != "/" && $path != $prefix && !str_starts_with($path, $prefix . "/")) {
                continue;
            }

            $title = basename($path);
            if (isset($page["meta"]["title"])) {
                $title = $page["meta"]["title"];
            }
            $order = 0;
            if (isset($page["meta"]["order"])) {
                $order = (int)$page["meta"]["order"];
            }

            $list[] = [
                "path" => $path,
                "file" => $page["file"],
                "title" => $title,
                "order" => $order,
                "meta" => $page["meta"],
            ];
        }

        usort($list, function ($a, $b) {
            if ($a["order"] != $b["order"]) {
                return $a["order"] <=> $b["order"];
            }
            return strcmp($a["path"], $b["path"]);
        });
        return $list;
    }

    // fills the statics for the wrapper view
    static function Load($path)
    {
        $page = self::All()[$path];
        $split = self::Split(file_get_contents($page["file"]), $page["file"]);

        self::$file = $page["file"];
        self::$path = $path;
        self::$meta = $split[0];
        self::$text = $split[1];
    }

    // a --- block at the very top is yaml front matter: [meta, text]
    static function Split($raw, $file)
    {
        if (!preg_match('/^---\r?\n(.*?)\r?\n---\r?\n?/s', $raw, $match)) {
            return [[], $raw];
        }

        $meta = Yaml::parse($match[1]);
        if ($meta === null) {
            $meta = [];
        }
        if (!is_array($meta)) {
            throw new RuntimeException("Front matter in $file has to be key: value pairs");
        }
        return [$meta, substr($raw, strlen($match[0]))];
    }

    // routing/route-blocks.md under /docs is /docs/routing/route-blocks, index files are their folder
    private static function RouteFor($folder, $prefix, $file)
    {
        $relative = substr($file, strlen($folder) + 1);
        $dot = strrpos($relative, ".");
        if ($dot !== false) {
            $relative = substr($relative, 0, $dot);
        }

        $parts = explode("/", $relative);
        if ($parts[count($parts) - 1] == "index") {
            array_pop($parts);
        }

        $path = rtrim($prefix, "/") . "/" . implode("/", $parts);
        if ($path != "/") {
            $path = rtrim($path, "/");
        }
        return $path;
    }

    // every file below a folder, dot files skipped
    private static function Files($folder)
    {
        $files = [];
        $items = scandir($folder);
        sort($items);
        foreach ($items as $item) {
            if (str_starts_with($item, ".")) {
                continue;
            }
            $path = $folder . "/" . $item;
            if (is_dir($path)) {
                $files = array_merge($files, self::Files($path));
                continue;
            }
            $files[] = $path;
        }
        return $files;
    }
}
