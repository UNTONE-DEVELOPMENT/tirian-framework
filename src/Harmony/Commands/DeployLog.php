<?php

namespace Tirian\Harmony\Commands;

use Tirian\Deploy\Deployer;
use Tirian\Harmony\HarmonyCommand;

class DeployLog extends HarmonyCommand
{
    public static $name = "deploy:log";
    public static $description = "show the deploy log: deploy:log [lines]";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $count = 50;
        if (isset($params[0])) {
            $count = (int)$params[0];
        }

        if (!file_exists(Deployer::LogPath())) {
            echo "No deploys logged yet\n";
            return;
        }

        $lines = file(Deployer::LogPath(), FILE_IGNORE_NEW_LINES);
        $lines = array_slice($lines, -$count);
        echo implode("\n", $lines) . "\n";
    }
}
