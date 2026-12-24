<?php

namespace Tirian\Harmony\Commands;

use Tirian\Debug\Timings;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Bun;
use Tirian\Internals\TaskRunner;

// systemd starts this again whenever it exits, so exiting is how it recovers from anything
class CronFast extends HarmonyCommand
{
    public static $name = "cron:fast";
    public static $group = "Tasks and services";
    public static $description = "keep running the tasks with a frequency under a minute (see cron:units)";

    // still using this much between tasks means something is leaking
    const MEMORY_LIMIT = 67108864;

    private $stop = false;

    function Run($params)
    {
        // timings are kept until the process ends, in dev that never stops growing
        Timings::$enabled = false;

        // systemctl stop lets the current task finish
        if (function_exists("pcntl_signal")) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, function () {
                $this->stop = true;
            });
        }

        // usually already there from the last deploy, only a change means restart
        $restart = Bun::LastRestart();

        // exiting without any would only make systemd start it over and over
        $tasks = TaskRunner::FastTasks();
        if (count($tasks) == 0) {
            echo "No tasks with a frequency under a minute, waiting for a deploy that adds one\n";
        }

        while (!$this->stop) {
            TaskRunner::FastTick($tasks);

            if (Bun::LastRestart() !== $restart) {
                echo "New deploy, restarting\n";
                return 0;
            }

            gc_collect_cycles();
            if (memory_get_usage() > self::MEMORY_LIMIT) {
                echo "Using too much memory, restarting\n";
                return 0;
            }
            sleep(1);
        }
        return 0;
    }
}
