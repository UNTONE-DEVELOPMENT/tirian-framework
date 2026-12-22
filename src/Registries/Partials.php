<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class Partials extends FilePathRegistry
{
    protected static $recursive = true;

    protected static function DefaultRoots()
    {
        return [[Utils::GetRoutesPath() . "/Partials", null]];
    }

    protected static function Entry($file, $root)
    {
        $name = substr(static::Relative($file, $root), 0, -4);
        return [$name, $file];
    }
}
