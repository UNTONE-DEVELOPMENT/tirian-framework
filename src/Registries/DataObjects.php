<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class DataObjects extends FileRegistry
{
    protected static function DefaultRoots()
    {
        return [[Utils::GetSitePath() . "/Objects", "Site\\Objects"]];
    }
}
