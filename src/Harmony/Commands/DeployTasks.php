<?php

namespace Tirian\Harmony\Commands;

use Throwable;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\TaskRunner;

class DeployTasks extends HarmonyCommand
{
    // cron can be running one of them already, with the old code
    const WAIT_SECONDS = 300;

    public static $name = "deploy:tasks";
    public static $group = "Release";
    public static $description = "run every task with \$onDeploy, deploys do this by themselves";

    function Run($params)
    {
        $tasks = TaskRunner::DeployTasks();
        if (count($tasks) == 0) {
            echo "No deploy tasks\n";
            return 0;
        }

        foreach ($tasks as $name) {
            $end = time() + self::WAIT_SECONDS;
            while (TaskRunner::IsRunning($name) && time() < $end) {
                sleep(1);
            }

            try {
                TaskRunner::Run($name);
            } catch (Throwable $e) {
                // the rest might need this one
                echo "Task '$name' failed: " . $e->getMessage() . "\n";
                return 1;
            }
        }
        return 0;
    }
}
