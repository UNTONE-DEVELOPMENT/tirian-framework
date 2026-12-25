<?php

namespace Tirian\Registries;

use RuntimeException;

// one registry per subclass: framework -> plugin entries -> site roots, later wins
abstract class FileRegistry
{
    protected static $recursive = false;

    private static $state = [];

    // roots are [path, namespace] pairs
    protected static function FrameworkRoot()
    {
        return null;
    }

    protected static function DefaultRoots()
    {
        return [];
    }

    // turns a file into [key, value], or null to skip it
    // Single/PortfolioKeys.php is Single.PortfolioKeys, class Site\Tasks\Single\PortfolioKeys
    protected static function Entry($file, $root)
    {
        return [str_replace("/", ".", self::NameIn($file, $root)), static::ClassFor($file, $root)];
    }

    // where a file is in its root, without the .php
    private static function NameIn($file, $root)
    {
        return substr($file, strlen(rtrim($root[0], "/") . "/"), -4);
    }

    // class name for a file, loads the file if composer doesn't know the namespace
    protected static function ClassFor($file, $root)
    {
        $class = $root[1] . "\\" . str_replace("/", "\\", self::NameIn($file, $root));
        if (!class_exists($class)) {
            require_once $file;
        }
        return $class;
    }

    private static function State()
    {
        $class = static::class;
        if (!isset(self::$state[$class])) {
            self::$state[$class] = [
                "siteRoots" => null,
                "pluginRoots" => [],
                "added" => [],
                "cache" => null,
            ];
        }
        return $class;
    }

    static function SetRoot($path, $namespace = null)
    {
        $class = self::State();
        self::$state[$class]["siteRoots"] = [[$path, $namespace]];
        self::$state[$class]["cache"] = null;
    }

    static function AddRoot($path, $namespace = null)
    {
        $class = self::State();
        if (self::$state[$class]["siteRoots"] === null) {
            self::$state[$class]["siteRoots"] = static::DefaultRoots();
        }
        self::$state[$class]["siteRoots"][] = [$path, $namespace];
        self::$state[$class]["cache"] = null;
    }

    // folders from plugins, below the site
    static function AddPluginRoot($path, $namespace = null)
    {
        $class = self::State();
        self::$state[$class]["pluginRoots"][] = [$path, $namespace];
        self::$state[$class]["cache"] = null;
    }

    static function Add($key, $value)
    {
        $class = self::State();
        self::$state[$class]["added"][$key] = $value;
        self::$state[$class]["cache"] = null;
    }

    protected static function SiteRoots()
    {
        $class = self::State();
        $siteRoots = self::$state[$class]["siteRoots"];
        if ($siteRoots === null) {
            $siteRoots = static::DefaultRoots();
        }
        return $siteRoots;
    }

    // every root in load order: framework, plugins, site
    protected static function Roots()
    {
        $class = self::State();
        $roots = [];

        $framework = static::FrameworkRoot();
        if ($framework !== null) {
            $roots[] = $framework;
        }
        foreach (self::$state[$class]["pluginRoots"] as $root) {
            $roots[] = $root;
        }

        foreach (static::SiteRoots() as $root) {
            $roots[] = $root;
        }
        return $roots;
    }

    static function GetAll()
    {
        $class = self::State();
        if (self::$state[$class]["cache"] !== null) {
            return self::$state[$class]["cache"];
        }

        $entries = [];

        $framework = static::FrameworkRoot();
        if ($framework !== null) {
            $entries = array_merge($entries, static::Scan($framework));
        }
        foreach (self::$state[$class]["pluginRoots"] as $root) {
            $entries = array_merge($entries, static::Scan($root));
        }
        $entries = array_merge($entries, self::$state[$class]["added"]);

        $siteRoots = self::$state[$class]["siteRoots"];
        if ($siteRoots === null) {
            $siteRoots = static::DefaultRoots();
        }
        foreach ($siteRoots as $root) {
            $entries = array_merge($entries, static::Scan($root));
        }

        self::$state[$class]["cache"] = $entries;
        return $entries;
    }

    static function Get($key)
    {
        $all = static::GetAll();
        if (!array_key_exists($key, $all)) {
            throw new RuntimeException("No entry '$key' in " . static::class);
        }
        return $all[$key];
    }

    static function Has($key)
    {
        return array_key_exists($key, static::GetAll());
    }

    protected static function Scan($root)
    {
        $entries = [];
        if (!is_dir($root[0])) {
            return $entries;
        }

        foreach (static::Files($root[0]) as $file) {
            $entry = static::Entry($file, $root);
            if ($entry === null) {
                continue;
            }
            $entries[$entry[0]] = $entry[1];
        }
        return $entries;
    }

    private static function Files($folder)
    {
        $files = [];
        $items = scandir($folder);
        sort($items);
        foreach ($items as $item) {
            if ($item == "." || $item == "..") {
                continue;
            }
            $path = $folder . "/" . $item;
            if (is_dir($path)) {
                if (static::$recursive) {
                    $files = array_merge($files, self::Files($path));
                }
                continue;
            }
            if (str_ends_with($item, ".php")) {
                $files[] = $path;
            }
        }
        return $files;
    }
}
