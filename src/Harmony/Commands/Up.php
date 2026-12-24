<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Maintenance;

class Up extends HarmonyCommand
{
    public static $group = "Release";
    public static $description = "turn maintenance mode off";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        Maintenance::Disable();
        echo "Maintenance off\n";
    }
}
