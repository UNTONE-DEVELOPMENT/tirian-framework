<?php

namespace Tirian\Harmony\Commands;

use Throwable;
use Tirian\Errors;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\TaskRunner;
use Tirian\Plugin;

class Cron extends HarmonyCommand
{
    public static $name = "cron";
    public static $group = "Tasks and services";
    public static $description = "run every task whose frequency has passed, meant to run every minute (see cron:units)";

    function Run($params)
    {
        foreach (Plugin::$enabled as $class => $plugin) {
            try {
                $plugin->OnCron();
            } catch (Throwable $e) {
                fwrite(STDERR, $class . " failed: " . $e->getMessage() . "\n");
                Errors::Report($e, "task", $class);
            }
        }

        $failed = TaskRunner::Tick();
        if ($failed > 0) {
            return 1;
        }
        return 0;
    }
}
