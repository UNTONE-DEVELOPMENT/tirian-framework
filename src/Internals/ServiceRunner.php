<?php

namespace Tirian\Internals;

use RuntimeException;
use Tirian\Registries\Services;
use Tirian\Utils\Utils;

// keeps every service of the site running from one process, like ./start on the old sites
class ServiceRunner
{
    const RESTART_DELAY = 3;

    private $children = [];
    private $stop = false;

    function Run()
    {
        if (function_exists("pcntl_signal")) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, function () {
                $this->stop = true;
            });
            pcntl_signal(SIGTERM, function () {
                $this->stop = true;
            });
        }

        $restart = Bun::LastRestart();

        // exiting without any would only make systemd start it over and over
        if (count(Services::GetAll()) == 0) {
            echo "No services, waiting for a deploy that adds one\n";
        }
        foreach (Services::GetAll() as $name => $folder) {
            $this->Start($name);
        }

        while (!$this->stop) {
            // this has old code too after a deploy, and there can be new services
            if (Bun::LastRestart() !== $restart) {
                echo "New deploy, restarting\n";
                break;
            }
            foreach ($this->children as $name => $child) {
                $this->Check($name, $child);
            }
            sleep(1);
        }

        $this->Shutdown();
        return 0;
    }

    // goes through harmony again, so a restarted service gets the current .env
    private function Start($name)
    {
        echo "Starting $name\n";
        $command = "exec " . escapeshellarg(Shell::PhpBinary()) . " harmony service " . escapeshellarg($name);
        $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, Utils::GetRootPath());
        if (!is_resource($process)) {
            throw new RuntimeException("Could not start $name");
        }
        $this->children[$name] = ["process" => $process, "stoppedAt" => null];
    }

    private function Check($name, $child)
    {
        if ($child["stoppedAt"] !== null) {
            if (time() - $child["stoppedAt"] >= self::RESTART_DELAY) {
                $this->Start($name);
            }
            return;
        }

        $status = proc_get_status($child["process"]);
        if ($status["running"]) {
            return;
        }
        echo "$name stopped (exit code " . $status["exitcode"] . "), restarting in " . self::RESTART_DELAY . " seconds\n";
        proc_close($child["process"]);
        $this->children[$name] = ["process" => null, "stoppedAt" => time()];
    }

    private function Shutdown()
    {
        foreach ($this->children as $child) {
            if ($child["process"] === null) {
                continue;
            }
            $status = proc_get_status($child["process"]);
            if ($status["running"]) {
                Shell::KillTree($status["pid"]);
            }
            proc_close($child["process"]);
        }
        $this->children = [];
    }
}
