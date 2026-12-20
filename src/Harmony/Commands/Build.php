<?php

namespace Tirian\Harmony\Commands;

use Tirian\Frontend\Builder;
use Tirian\Harmony\HarmonyCommand;

class Build extends HarmonyCommand
{
    public static $description = "build the frontend for production: build [--artifact]";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        Builder::Build();

        if (in_array("--artifact", $params)) {
            $file = Builder::Artifact();
            echo "Wrote " . $file . "\n";
        }
    }
}
