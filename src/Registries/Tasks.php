<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class Tasks extends FileRegistry
{
    protected static $recursive = true;

    protected static function FrameworkRoot()
    {
        return [Utils::GetFrameworkPath() . "/Tasks", "Tirian\\Tasks"];
    }

    protected static function DefaultRoots()
    {
        return [[Utils::GetSitePath() . "/Tasks", "Site\\Tasks"]];
    }
}
