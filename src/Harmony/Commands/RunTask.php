<?php

namespace Tirian\Harmony\Commands;

use Throwable;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\TaskRunner;

class RunTask extends HarmonyCommand
{
    public static $name = "task";
    public static $description = "run a task: task <Name>, use dots for folders (Single.PortfolioKeys), no name lists them";

    function Run($params)
    {
        if (!isset($params[0])) {
            echo "Available tasks:\n";
            foreach (TaskRunner::Available() as $task => $class) {
                echo "  " . $task . "\n";
            }
            return 0;
        }

        try {
            TaskRunner::Run($params[0]);
        } catch (Throwable $e) {
            // already logged by the runner
            return 1;
        }
        return 0;
    }
}
