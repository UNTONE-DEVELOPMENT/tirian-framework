<?php

namespace Tirian\Internals;

// runs commands and reads their output line by line
class Shell
{
    // streams every output line to $onLine, returns the exit code
    static function Run($command, $cwd, $onLine = null, $env = null)
    {
        $pipes = [];
        $process = proc_open($command, [1 => ["pipe", "w"], 2 => ["redirect", 1]], $pipes, $cwd, $env);
        if (!is_resource($process)) {
            return 127;
        }

        while (($line = fgets($pipes[1])) !== false) {
            if ($onLine !== null) {
                $onLine(rtrim($line, "\r\n"));
            }
        }
        fclose($pipes[1]);
        return proc_close($process);
    }

    // returns [code, output]
    static function Capture($command, $cwd)
    {
        $lines = [];
        $code = self::Run($command, $cwd, function ($line) use (&$lines) {
            $lines[] = $line;
        });
        return [$code, implode("\n", $lines)];
    }

    static function Exists($program)
    {
        $result = self::Capture("command -v " . escapeshellarg($program), getcwd());
        return $result[0] == 0;
    }

    // the cli php, PHP_BINARY is php-fpm when running behind a web server
    static function PhpBinary()
    {
        if (PHP_SAPI == "cli") {
            return PHP_BINARY;
        }
        return "php";
    }

    // pids of everything below $pid
    static function Descendants($pid)
    {
        $found = [];
        $result = self::Capture("pgrep -P " . (int)$pid, getcwd());
        foreach (explode("\n", $result[1]) as $line) {
            $child = (int)trim($line);
            if ($child > 0) {
                $found[] = $child;
                $found = array_merge($found, self::Descendants($child));
            }
        }
        return $found;
    }

    // a zombie that nobody collected yet counts as dead
    static function IsAlive($pid)
    {
        $result = self::Capture("ps -o stat= -p " . (int)$pid, getcwd());
        $state = trim($result[1]);
        if ($state == "") {
            return false;
        }
        return !str_starts_with($state, "Z");
    }

    // stops a process and all its children, kills what is left after a few seconds
    static function KillTree($pid)
    {
        $pids = array_merge([$pid], self::Descendants($pid));
        foreach ($pids as $target) {
            posix_kill($target, SIGTERM);
        }

        $end = microtime(true) + 5;
        while (microtime(true) < $end) {
            $alive = false;
            foreach ($pids as $target) {
                if (self::IsAlive($target)) {
                    $alive = true;
                }
            }
            if (!$alive) {
                return;
            }
            usleep(100000);
        }
        foreach ($pids as $target) {
            posix_kill($target, SIGKILL);
        }
    }
}
