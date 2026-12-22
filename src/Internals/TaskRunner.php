<?php

namespace Tirian\Internals;

use RuntimeException;
use Throwable;
use Tirian\Database\Connection;
use Tirian\Errors;
use Tirian\Registries\Tasks;
use Tirian\Task;
use Tirian\Utils\Utils;

class TaskRunner
{
    // how much of a run's output is kept, the end of it
    const OUTPUT_LIMIT = 65536;
    const KEEP_RUNS_DAYS = 30;

    static function Create($name)
    {
        if (!Tasks::Has($name)) {
            $file = str_replace(".", "/", $name);
            throw new RuntimeException("Task '$name' not found, expected site/Tasks/$file.php");
        }
        $class = Tasks::Get($name);
        if (!is_subclass_of($class, Task::class)) {
            throw new RuntimeException("$class has to extend Tirian\\Task");
        }
        $task = new $class();
        $task->taskName = $name;
        return $task;
    }

    // throws when the task fails, after logging it
    static function Run($name)
    {
        $task = self::Create($name);

        $lock = self::Lock($name);
        if ($lock === null) {
            throw new RuntimeException("Task '$name' is already running");
        }
        try {
            self::RunLocked($name, $task);
        } finally {
            self::Unlock($lock);
        }
    }

    // runs a task in the background, for web requests
    static function Spawn($name)
    {
        $command = "cd " . escapeshellarg(Utils::GetRootPath()) . " && ";
        $command .= "nohup " . escapeshellarg(Shell::PhpBinary()) . " harmony task " . escapeshellarg($name);
        $command .= " > /dev/null 2>&1 &";
        exec($command);
    }

    // still prints everything, and keeps a copy for System_Task_Runs
    private static function RunLocked($name, $task)
    {
        $frequency = $task->frequency;
        if ($frequency !== null) {
            $frequency = (int)$frequency;
        }

        Connection::execOperation(
            "REPLACE INTO System_Tasks (TaskName, Frequency, LastRan, Status) VALUES (?, ?, ?, 'running')",
            "sis",
            [$name, $frequency, date("Y-m-d H:i:s")]
        );
        Connection::insert("System_Task_Runs", [
            "TaskName" => $name,
            "Started" => date("Y-m-d H:i:s"),
            "Status" => "running",
        ]);
        $run = Connection::getLastInsertId();
        $started = microtime(true);

        $output = "";
        $level = ob_get_level();
        ob_start(function ($chunk) use (&$output) {
            $output = substr($output . $chunk, -self::OUTPUT_LIMIT);
            return $chunk;
        }, 1);

        $task->Log("\033[36mRunning task " . $name . "\033[0m");
        try {
            $task->Run();
        } catch (Throwable $e) {
            $task->Log("\033[31mTask " . $name . " failed: " . $e->getMessage() . "\033[0m");
            $task->Log("Exception type: " . get_class($e));
            $task->Log("In " . $e->getFile() . ":" . $e->getLine());
            $task->Log("Stack trace:\n" . $e->getTraceAsString());
            self::EndOutput($level);
            Errors::Report($e, "task", $name);
            self::Finish($name, $run, "failed", $started, $output);
            throw $e;
        }

        $task->Log("\033[32mFinished task " . $name . "\033[0m");
        self::EndOutput($level);
        self::Finish($name, $run, "success", $started, $output);
    }

    // the task can leave its own buffers open when it throws
    private static function EndOutput($level)
    {
        while (ob_get_level() > $level) {
            ob_end_flush();
        }
    }

    private static function Finish($name, $run, $status, $started, $output)
    {
        self::Status($name, $status);
        Connection::execOperation("UPDATE System_Task_Runs SET Status = ?, Duration = ?, Output = ? WHERE ID = ?",
            "sdsi", [$status, microtime(true) - $started, mb_scrub($output, "UTF-8"), $run]);
        Connection::execOperation("DELETE FROM System_Task_Runs WHERE TaskName = ? AND Started < ?",
            "ss", [$name, date("Y-m-d H:i:s", time() - self::KEEP_RUNS_DAYS * 86400)]);
    }

    private static function Status($name, $status)
    {
        Connection::execOperation("UPDATE System_Tasks SET Status = ? WHERE TaskName = ?", "ss", [$status, $name]);
    }

    // tasks the registry knows, name => class
    static function Available()
    {
        $all = Tasks::GetAll();
        ksort($all);
        return $all;
    }

    // name => frequency for every task that has one
    static function Scheduled()
    {
        $scheduled = [];
        foreach (self::Available() as $name => $class) {
            $task = new $class();
            if ($task->frequency === null) {
                continue;
            }
            $scheduled[$name] = (int)$task->frequency;
        }
        return $scheduled;
    }

    // one cron tick: runs every scheduled task that is due, returns how many failed
    static function Tick()
    {
        // the pid is there while it runs, a long task isn't the same as cron being dead
        file_put_contents(self::CronPath(), getmypid());

        $lastRan = [];
        $rows = Connection::execSimpleSelect("SELECT TaskName, LastRan FROM System_Tasks");
        foreach ($rows as $row) {
            $lastRan[$row["TaskName"]] = strtotime($row["LastRan"]);
        }

        $failed = 0;
        foreach (self::Scheduled() as $name => $frequency) {
            if (isset($lastRan[$name]) && time() - $lastRan[$name] < $frequency) {
                continue;
            }

            // a slow task from an earlier tick may still be running
            $lock = self::Lock($name);
            if ($lock === null) {
                continue;
            }

            try {
                self::RunLocked($name, self::Create($name));
            } catch (Throwable $e) {
                $failed++;
            }

            self::Unlock($lock);
        }

        file_put_contents(self::CronPath(), "");
        return $failed;
    }

    // when harmony cron last ran, null if it never has
    static function LastTick()
    {
        $file = self::CronPath();
        if (!file_exists($file)) {
            return null;
        }
        $pid = trim(file_get_contents($file));
        if ($pid != "" && is_dir("/proc/" . $pid)) {
            return time();
        }
        return filemtime($file);
    }

    private static function CronPath()
    {
        return self::Folder() . "/cron";
    }

    static function IsRunning($name)
    {
        if (!file_exists(self::LockPath($name))) {
            return false;
        }
        $lock = self::Lock($name);
        if ($lock === null) {
            return true;
        }
        self::Unlock($lock);
        return false;
    }

    private static function LockPath($name)
    {
        return self::Folder() . "/" . $name . ".lock";
    }

    private static function Folder()
    {
        $folder = Utils::GetStoragePath() . "/tasks";
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        return $folder;
    }

    // null when something else has it
    private static function Lock($name)
    {
        $file = self::LockPath($name);
        $created = !file_exists($file);

        $lock = @fopen($file, "c");
        if ($lock === false) {
            throw new RuntimeException("Can't open $file, check who owns storage/tasks");
        }
        // cron and the web server are often different users
        if ($created) {
            chmod($file, 0666);
        }

        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return null;
        }
        return $lock;
    }

    private static function Unlock($lock)
    {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
