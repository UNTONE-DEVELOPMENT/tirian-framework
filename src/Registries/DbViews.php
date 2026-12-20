<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

// database views, not page views
class DbViews extends FileRegistry
{
    protected static function ExtRoot()
    {
        return [Utils::GetCustomPath() . "/Views", "TirianExt\\Views"];
    }

    protected static function DefaultRoots()
    {
        return [[Utils::GetSrcPath() . "/Views", "App\\Views"]];
    }
}
