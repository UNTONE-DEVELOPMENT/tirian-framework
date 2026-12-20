<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class RouteExtensions extends FileRegistry
{
    protected static function FrameworkRoot()
    {
        return [Utils::GetFrameworkPath() . "/RouteExtensions", "Tirian\\RouteExtensions"];
    }

    protected static function ExtRoot()
    {
        return [Utils::GetCustomPath() . "/RouteExtensions", "TirianExt\\RouteExtensions"];
    }

    protected static function DefaultRoots()
    {
        return [[Utils::GetSrcPath() . "/RouteExtensions", "App\\RouteExtensions"]];
    }

    // extensions are keyed by their static $key
    protected static function Entry($file, $root)
    {
        $class = static::ClassFor($file, $root);
        $key = $class::$key;
        if ($key == "") {
            return null;
        }
        return [$key, $class];
    }
}
