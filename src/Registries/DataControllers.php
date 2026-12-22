<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class DataControllers extends FileRegistry
{
    protected static function DefaultRoots()
    {
        return [[Utils::GetSitePath() . "/DataControllers", "Site\\DataControllers"]];
    }
}
