<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class DataControllers extends FileRegistry
{
    protected static function ExtRoot()
    {
        return [Utils::GetCustomPath() . "/DataControllers", "TirianExt\\DataControllers"];
    }

    protected static function DefaultRoots()
    {
        return [[Utils::GetSrcPath() . "/DataControllers", "App\\DataControllers"]];
    }
}
