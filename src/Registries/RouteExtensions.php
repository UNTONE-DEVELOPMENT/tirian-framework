<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class RouteExtensions extends FileRegistry
{
    protected static function FrameworkRoot()
    {
        return [Utils::GetFrameworkPath() . "/RouteExtensions", "Tirian\\RouteExtensions"];
    }

    protected static function DefaultRoots()
    {
        return [[Utils::GetRoutesPath() . "/Extensions", "Site\\Routes\\Extensions"]];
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
