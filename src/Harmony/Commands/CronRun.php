<?php

namespace Tirian\Harmony\Commands;

use RuntimeException;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

// harmony service all keeps this running
class CronRun extends HarmonyCommand
{
    public static $name = "cron:run";
    public static $group = "Tasks and services";
    public static $description = "keep running harmony cron every minute (see service all)";

    private $stop = false;

    function Run($params)
    {
        // the current tick still finishes
        if (function_exists("pcntl_signal")) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, function () {
                $this->stop = true;
            });
        }

        $last = null;
        while (!$this->stop) {
            $minute = intdiv(time(), 60);
            if ($minute !== $last) {
                $last = $minute;
                $this->Tick();
            }
            sleep(1);
        }
        return 0;
    }

    // its own process, so every tick has the current code and .env and nothing leaks
    private function Tick()
    {
        $command = "exec " . escapeshellarg(Shell::PhpBinary()) . " harmony cron";
        $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, Utils::GetRootPath());
        if (!is_resource($process)) {
            throw new RuntimeException("Could not start harmony cron");
        }
        while (proc_get_status($process)["running"]) {
            usleep(200000);
        }
        proc_close($process);
    }
}
