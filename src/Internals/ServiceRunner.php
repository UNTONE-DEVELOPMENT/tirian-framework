<?php

namespace Tirian\Internals;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Registries\Services;
use Tirian\Utils\Utils;

// keeps cron and every service of the site running from one process, like ./start on the old sites
class ServiceRunner
{
    const RESTART_DELAY = 3;
    // how long a task can keep going after systemctl stop
    const CRON_WAIT = 30;
    const CRON = ["cron:run", "cron:fast"];

    private $children = [];
    private $stop = false;
    private $deployed = false;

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

        foreach (Services::GetAll() as $name => $folder) {
            $this->Start($name);
        }
        if (FrameworkConfig::Get("DB_HOST") != "") {
            $this->Start("cron:run");
            if (count(TaskRunner::FastTasks()) > 0) {
                $this->Start("cron:fast");
            }
        }
        // exiting without any would only make systemd start it over and over
        if (count($this->children) == 0) {
            echo "Nothing to run, waiting for a deploy that adds something\n";
        }

        while (!$this->stop) {
            // this has old code too after a deploy, and there can be new services
            if (!$this->deployed && Bun::LastRestart() !== $restart) {
                echo "New deploy, restarting\n";
                $this->deployed = true;
                $this->StopCron();
            }
            // a long task gets to finish first, services restart by themselves until then
            if ($this->deployed && !$this->CronRunning()) {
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
        $command = "exec " . escapeshellarg(Shell::PhpBinary()) . " harmony ";
        if (!in_array($name, self::CRON)) {
            $command .= "service ";
        }
        $command .= escapeshellarg($name);
        $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, Utils::GetRootPath());
        if (!is_resource($process)) {
            throw new RuntimeException("Could not start $name");
        }
        $this->children[$name] = ["process" => $process, "stoppedAt" => null];
    }

    private function Check($name, $child)
    {
        if ($this->deployed && in_array($name, self::CRON)) {
            return;
        }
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

    // only the loop gets the signal, so the task it's running can finish
    private function StopCron()
    {
        foreach (self::CRON as $name) {
            $process = $this->children[$name]["process"] ?? null;
            if ($process !== null) {
                proc_terminate($process, SIGTERM);
            }
        }
    }

    private function CronRunning()
    {
        foreach (self::CRON as $name) {
            $process = $this->children[$name]["process"] ?? null;
            if ($process !== null && proc_get_status($process)["running"]) {
                return true;
            }
        }
        return false;
    }

    private function Shutdown()
    {
        $this->StopCron();
        foreach ($this->children as $name => $child) {
            if (!in_array($name, self::CRON)) {
                $this->Kill($child);
            }
        }

        $end = time() + self::CRON_WAIT;
        while ($this->CronRunning() && time() < $end) {
            usleep(200000);
        }
        foreach (self::CRON as $name) {
            if (isset($this->children[$name])) {
                $this->Kill($this->children[$name]);
            }
        }
        $this->children = [];
    }

    private function Kill($child)
    {
        if ($child["process"] === null) {
            return;
        }
        $status = proc_get_status($child["process"]);
        if ($status["running"]) {
            Shell::KillTree($status["pid"]);
        }
        proc_close($child["process"]);
    }
}
