<?php

namespace Tirian\Internals;

use RuntimeException;
use Throwable;
use Tirian\Database\Connection;
use Tirian\Registries\Tasks;
use Tirian\Task;
use Tirian\Utils\Utils;

class TaskRunner
{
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
        $frequency = $task->frequency;
        if ($frequency !== null) {
            $frequency = (int)$frequency;
        }

        Connection::execOperation(
            "REPLACE INTO System_Tasks (TaskName, Frequency, LastRan, Status) VALUES (?, ?, ?, 'running')",
            "sis",
            [$name, $frequency, date("Y-m-d H:i:s")]
        );

        $task->Log("\033[36mRunning task " . $name . "\033[0m");
        try {
            $task->Run();
        } catch (Throwable $e) {
            self::Status($name, "failed");
            $task->Log("\033[31mTask " . $name . " failed: " . $e->getMessage() . "\033[0m");
            $task->Log("Exception type: " . get_class($e));
            $task->Log("In " . $e->getFile() . ":" . $e->getLine());
            $task->Log("Stack trace:\n" . $e->getTraceAsString());
            throw $e;
        }

        self::Status($name, "success");
        $task->Log("\033[32mFinished task " . $name . "\033[0m");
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
                self::Run($name);
            } catch (Throwable $e) {
                $failed++;
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $failed;
    }

    private static function Lock($name)
    {
        $folder = Utils::GetStoragePath() . "/tasks";
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        $lock = fopen($folder . "/" . $name . ".lock", "c");
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return null;
        }
        return $lock;
    }
}
