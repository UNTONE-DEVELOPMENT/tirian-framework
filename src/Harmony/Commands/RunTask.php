<?php

namespace Tirian\Harmony\Commands;

use RuntimeException;
use Throwable;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\TaskRunner;

class RunTask extends HarmonyCommand
{
    public static $name = "task";
    public static $group = "Tasks and services";
    public static $usage = "[Name]";
    public static $description = "run a task, use dots for folders (Single.PortfolioKeys), no name lists them";

    function Run($params)
    {
        if (!isset($params[0])) {
            echo "Available tasks:\n";
            foreach (TaskRunner::Available() as $task => $class) {
                echo "  " . $task . "\n";
            }
            return 0;
        }

        // these throw before there's a run to log
        TaskRunner::Create($params[0]);
        if (TaskRunner::IsRunning($params[0])) {
            throw new RuntimeException("Task '" . $params[0] . "' is already running");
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
