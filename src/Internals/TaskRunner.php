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

    // tasks that run more often than this belong to cron:fast, cron only runs once a minute
    const FAST_BELOW = 60;
    // cron:fast writes every second, a deploy restarts it well within this
    const FAST_SEEN_SECONDS = 20;
    // one that keeps failing fails thousands of times a day
    const KEEP_FAST_FAILURES = 500;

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

    // still prints everything, and keeps a copy for Tirian_Task_Runs
    private static function RunLocked($name, $task)
    {
        $frequency = $task->frequency;
        if ($frequency !== null) {
            $frequency = (int)$frequency;
        }
        $fast = self::IsFast($frequency);
        $date = date("Y-m-d H:i:s");

        Connection::execOperation(
            "REPLACE INTO Tirian_Tasks (Task_Name, Frequency, Last_Ran, Status) VALUES (?, ?, ?, 'running')",
            "sis",
            [$name, $frequency, $date]
        );
        // fast tasks only save the runs that fail
        $run = null;
        if (!$fast) {
            $run = self::SaveRun($name, $date);
        }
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
            if ($fast) {
                // cron:fast keeps its connection, a transaction left open would swallow everything after it
                Connection::execSimpleOperation("ROLLBACK");
                $run = self::SaveRun($name, $date);
                self::DropOldFailures($name);
            }
            self::Finish($name, $run, "failed", $started, $output);
            throw $e;
        }

        $task->Log("\033[32mFinished task " . $name . "\033[0m");
        self::EndOutput($level);
        self::Finish($name, $run, "success", $started, $output);
    }

    private static function SaveRun($name, $date)
    {
        Connection::insert("Tirian_Task_Runs", [
            "Task_Name" => $name,
            "Started" => $date,
            "Status" => "running",
        ]);
        return Connection::getLastInsertId();
    }

    private static function DropOldFailures($name)
    {
        Connection::execOperation("DELETE FROM Tirian_Task_Runs WHERE Task_Name = ? AND ID <= (
                SELECT ID FROM (
                    SELECT ID FROM Tirian_Task_Runs WHERE Task_Name = ? ORDER BY ID DESC LIMIT 1 OFFSET " . self::KEEP_FAST_FAILURES . "
                ) AS Oldest
            )", "ss", [$name, $name]);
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
        if ($run !== null) {
            Connection::execOperation("UPDATE Tirian_Task_Runs SET Status = ?, Duration = ?, Output = ? WHERE ID = ?",
                "sdsi", [$status, microtime(true) - $started, mb_scrub($output, "UTF-8"), $run]);
        }
        Connection::execOperation("DELETE FROM Tirian_Task_Runs WHERE Task_Name = ? AND Started < ?",
            "ss", [$name, date("Y-m-d H:i:s", time() - self::KEEP_RUNS_DAYS * 86400)]);
    }

    private static function Status($name, $status)
    {
        Connection::execOperation("UPDATE Tirian_Tasks SET Status = ? WHERE Task_Name = ?", "ss", [$status, $name]);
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

    // names of the tasks every deploy runs
    static function DeployTasks()
    {
        $names = [];
        foreach (self::Available() as $name => $class) {
            $task = new $class();
            if ($task->onDeploy === true) {
                $names[] = $name;
            }
        }
        return $names;
    }

    static function IsFast($frequency)
    {
        return $frequency !== null && $frequency < self::FAST_BELOW;
    }

    // name => frequency for the ones cron:fast runs
    static function FastTasks()
    {
        $fast = [];
        foreach (self::Scheduled() as $name => $frequency) {
            if (self::IsFast($frequency)) {
                $fast[$name] = $frequency;
            }
        }
        return $fast;
    }

    // one cron tick: runs every scheduled task that is due, returns how many failed
    // fast tasks are left to cron:fast
    static function Tick()
    {
        // the pid is there while it runs, a long task isn't the same as cron being dead
        file_put_contents(self::CronPath(), getmypid());

        $tasks = [];
        foreach (self::Scheduled() as $name => $frequency) {
            if (!self::IsFast($frequency)) {
                $tasks[$name] = $frequency;
            }
        }
        $failed = self::RunDue($tasks, self::LastRan());

        file_put_contents(self::CronPath(), "");
        return $failed;
    }

    // one pass of cron:fast, throws when the database is gone
    static function FastTick($tasks)
    {
        $file = self::FastPath();
        // php remembers what it knows about files, and this process stays around
        clearstatcache();

        // the last fast task was removed, so nothing should miss it
        if (count($tasks) == 0) {
            if (file_exists($file)) {
                unlink($file);
            }
            return 0;
        }

        $lastRan = self::LastRan();
        // after the query, so it doesn't look alive while it can't reach the database
        self::Folder();
        file_put_contents($file, getmypid());
        return self::RunDue($tasks, $lastRan);
    }

    private static function LastRan()
    {
        $lastRan = [];
        $rows = Connection::execSimpleSelect("SELECT Task_Name, Last_Ran FROM Tirian_Tasks");
        foreach ($rows as $row) {
            $lastRan[$row["Task_Name"]] = strtotime($row["Last_Ran"]);
        }
        return $lastRan;
    }

    private static function RunDue($tasks, $lastRan)
    {
        $failed = 0;
        foreach ($tasks as $name => $frequency) {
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

    // when cron:fast was last seen and if that's too long ago, null when the site has no fast tasks
    static function FastStatus()
    {
        $tasks = self::FastTasks();
        if (count($tasks) == 0) {
            return null;
        }

        $seen = self::LastFastTick();
        $late = $seen === null || time() - $seen > self::FAST_SEEN_SECONDS;
        return ["tasks" => array_keys($tasks), "seen" => $seen, "late" => $late];
    }

    private static function LastFastTick()
    {
        $file = self::FastPath();
        if (!file_exists($file)) {
            return null;
        }
        $pid = trim(file_get_contents($file));
        if ($pid != "") {
            // the pid stays in the file when it dies, something else can have it by now
            $command = @file_get_contents("/proc/" . $pid . "/cmdline");
            if ($command !== false && str_contains($command, "cron:fast")) {
                return time();
            }
        }
        return filemtime($file);
    }

    // doesn't create the folder, env:check can be run by a different user than cron
    private static function FastPath()
    {
        return Utils::GetStoragePath() . "/tasks/cron-fast";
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
