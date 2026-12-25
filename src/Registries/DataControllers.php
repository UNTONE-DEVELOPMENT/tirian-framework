<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class DataControllers extends FileRegistry
{
    protected static $recursive = true;

    protected static function DefaultRoots()
    {
        return [[Utils::GetSitePath() . "/DataControllers", "Site\\DataControllers"]];
    }
}
