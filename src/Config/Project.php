<?php

namespace Tirian\Config;

use RuntimeException;

class Project
{
    static $root = null;
    static $json = null;

    static function SetRoot($path)
    {
        self::$root = rtrim(str_replace("\\", "/", $path), "/");
        self::$json = null;
    }

    static function Root()
    {
        if (self::$root !== null) {
            return self::$root;
        }

        $starts = [];
        if (PHP_SAPI == "cli") {
            if (isset($_SERVER['argv'][0])) {
                $script = realpath($_SERVER['argv'][0]);
                if ($script !== false) {
                    $starts[] = dirname($script);
                }
            }
            $starts[] = getcwd();
        } else {
            if (isset($_SERVER['DOCUMENT_ROOT'])) {
                $starts[] = $_SERVER['DOCUMENT_ROOT'];
            }
            if (isset($_SERVER['SCRIPT_FILENAME'])) {
                $starts[] = dirname($_SERVER['SCRIPT_FILENAME']);
            }
        }

        foreach ($starts as $start) {
            $dir = str_replace("\\", "/", $start);
            while ($dir != "" && $dir != "/" && $dir != ".") {
                if (file_exists($dir . "/tirian.json")) {
                    self::$root = $dir;
                    return $dir;
                }
                $parent = dirname($dir);
                if ($parent == $dir) {
                    break;
                }
                $dir = $parent;
            }
        }

        throw new RuntimeException("tirian.json not found, every Tirian project needs one in its root (it may be just {\"name\": \"x\"})");
    }

    static function Data()
    {
        if (self::$json !== null) {
            return self::$json;
        }

        $file = self::Root() . "/tirian.json";
        $data = json_decode(file_get_contents($file), true);
        if (!is_array($data)) {
            throw new RuntimeException("tirian.json is not valid json: " . json_last_error_msg());
        }
        self::$json = $data;
        return $data;
    }

    // dotted path, like "plugins.deploy.repository"
    static function Json($path = null, $default = null)
    {
        $data = self::Data();
        if ($path === null) {
            return $data;
        }

        foreach (explode(".", $path) as $part) {
            if (!is_array($data) || !array_key_exists($part, $data)) {
                return $default;
            }
            $data = $data[$part];
        }
        return $data;
    }

    static function Name()
    {
        return self::Json("name", "tirian");
    }
}
