<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class Views extends FilePathRegistry
{
    protected static $recursive = true;

    protected static function DefaultRoots()
    {
        return [[Utils::GetAppPath() . "/views", null]];
    }

    // foo/bar.php and foo.bar.php both become /foo/bar, index becomes /
    protected static function Entry($file, $root)
    {
        $path = static::Relative($file, $root);
        $path = substr($path, 0, -4);
        $path = str_replace(".", "/", $path);

        $parts = explode("/", $path);
        if ($parts[count($parts) - 1] == "index") {
            array_pop($parts);
        }
        return ["/" . implode("/", $parts), $file];
    }

    // parts starting with * (like *404) are never routed
    static function IsRouted($key)
    {
        foreach (explode("/", $key) as $part) {
            if (str_starts_with($part, "*")) {
                return false;
            }
        }
        return true;
    }
}
