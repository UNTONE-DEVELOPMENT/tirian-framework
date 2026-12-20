<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\TaskRunner;

class Cron extends HarmonyCommand
{
    public static $name = "cron";
    public static $description = "run every task whose frequency has passed, meant to run every minute (see cron:units)";

    function Run($params)
    {
        $failed = TaskRunner::Tick();
        if ($failed > 0) {
            return 1;
        }
        return 0;
    }
}
