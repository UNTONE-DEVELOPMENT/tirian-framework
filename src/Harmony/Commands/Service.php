<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Bun;
use Tirian\Internals\ServiceRunner;
use Tirian\Registries\Services;
use Tirian\Utils\Utils;

class Service extends HarmonyCommand
{
    public static $group = "Tasks and services";
    public static $usage = "[Name|all]";
    public static $description = "run one bun service, or cron and all of them, no name lists them";

    function Run($params)
    {
        if (!isset($params[0])) {
            echo "Available services:\n";
            foreach (Services::GetAll() as $name => $folder) {
                echo "  " . $name . "\n";
            }
            return 0;
        }

        if ($params[0] == "all") {
            $runner = new ServiceRunner();
            return $runner->Run();
        }

        Bun::Check();
        $command = Bun::ServiceCommand($params[0]);
        chdir(Utils::GetRootPath());

        // bun takes over this process, so systemd's stop signal goes straight to it
        if (function_exists("pcntl_exec")) {
            pcntl_exec("/bin/sh", ["-c", $command[0]], array_merge(getenv(), $command[1]));
        }

        $process = proc_open($command[0], [STDIN, STDOUT, STDERR], $pipes, Utils::GetRootPath(), array_merge(getenv(), $command[1]));
        return proc_close($process);
    }
}
