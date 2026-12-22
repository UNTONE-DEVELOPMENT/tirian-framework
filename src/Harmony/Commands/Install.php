<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Bun;

class Install extends HarmonyCommand
{
    public static $description = "write the root package.json and bun install everything: install [--frozen]";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        if (Bun::WriteRootPackage()) {
            echo "Updated package.json workspaces\n";
        }

        $code = Bun::Install(in_array("--frozen", $params), function ($line) {
            echo $line . "\n";
        });
        return $code;
    }
}
