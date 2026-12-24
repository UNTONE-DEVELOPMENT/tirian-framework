<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Maintenance;

class Down extends HarmonyCommand
{
    public static $group = "Release";
    public static $usage = "[retry seconds]";
    public static $description = "turn maintenance mode on";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $retry = 60;
        if (isset($params[0])) {
            $retry = (int)$params[0];
        }
        Maintenance::Enable($retry);
        echo "Maintenance on (" . Maintenance::FlagPath() . ")\n";
    }
}
