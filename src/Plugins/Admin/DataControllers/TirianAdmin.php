<?php

namespace Tirian\Plugins\Admin\DataControllers;

use Tirian\API\API;
use Tirian\API\DataController;
use Tirian\API\Response;
use Tirian\Config\FrameworkConfig;
use Tirian\Database\Connection;
use Tirian\Internals\Bun;
use Tirian\Internals\ServiceStatus;
use Tirian\Internals\TaskRunner;
use Tirian\Maintenance;
use Tirian\Registries\Services;
use Tirian\Registries\Tasks;
use Tirian\Utils\Utils;

// /api/tirian_admin/...
class TirianAdmin extends DataController
{
    const ROUTE = ["tirianAdmin"];

    #[API(method: 'POST', path: 'overview', route: self::ROUTE)]
    function Overview()
    {
        return [
            "maintenance" => Maintenance::IsOn(),
            "cron" => TaskRunner::LastTick(),
            "fastCron" => TaskRunner::FastStatus(),
            "tasks" => $this->TaskRows(),
            "services" => ServiceStatus::All(),
            "php" => PHP_VERSION,
            "dev" => FrameworkConfig::IsDev(),
            "diskFree" => disk_free_space(Utils::GetRootPath()),
            "diskTotal" => disk_total_space(Utils::GetRootPath()),
        ];
    }

    #[API(method: 'POST', path: 'maintenance', route: self::ROUTE)]
    function Maintenance()
    {
        if (($_POST["on"] ?? false) == true) {
            Maintenance::Enable();
        } else {
            Maintenance::Disable();
        }
        return new Response(true);
    }

    #[API(method: 'POST', path: 'tasks', route: self::ROUTE)]
    function Tasks()
    {
        return [
            "cron" => TaskRunner::LastTick(),
            "fastCron" => TaskRunner::FastStatus(),
            "tasks" => $this->TaskRows(),
        ];
    }

    #[API(method: 'POST', path: 'run_task', route: self::ROUTE)]
    function RunTask()
    {
        $name = $_POST["task"] ?? "";
        if (!is_string($name) || !Tasks::Has($name)) {
            return Response::UserError("That task doesn't exist");
        }
        if (TaskRunner::IsRunning($name)) {
            return Response::UserError($name . " is already running");
        }
        TaskRunner::Spawn($name);
        return new Response(true);
    }

    #[API(method: 'POST', path: 'task_runs', route: self::ROUTE)]
    function TaskRuns()
    {
        $name = $_POST["task"] ?? "";
        if (!is_string($name) || !Tasks::Has($name)) {
            return Response::UserError("That task doesn't exist");
        }

        $rows = Connection::execSelect("SELECT ID, Started, Duration, Status FROM Tirian_Task_Runs
            WHERE Task_Name = ? ORDER BY ID DESC LIMIT 50", "s", [$name]);

        $running = TaskRunner::IsRunning($name);
        $runs = [];
        foreach ($rows as $index => $row) {
            // only the newest one can still be going
            $runs[] = [
                "id" => (int)$row["ID"],
                "started" => strtotime($row["Started"]),
                "duration" => $this->Seconds($row["Duration"]),
                "status" => $this->RealStatus($row["Status"], $running && $index == 0),
            ];
        }
        return $runs;
    }

    #[API(method: 'POST', path: 'task_output', route: self::ROUTE)]
    function TaskOutput()
    {
        $rows = Connection::execSelect("SELECT Output FROM Tirian_Task_Runs WHERE ID = ?", "i", [(int)($_POST["id"] ?? 0)]);
        if (count($rows) == 0) {
            return Response::UserError("That run doesn't exist");
        }

        // terminal colours
        $output = preg_replace('/\033\[[0-9;]*m/', "", (string)$rows[0]["Output"]);
        return ["output" => $output];
    }

    #[API(method: 'POST', path: 'services', route: self::ROUTE)]
    function Services()
    {
        return ServiceStatus::All();
    }

    #[API(method: 'POST', path: 'restart_service', route: self::ROUTE)]
    function RestartService()
    {
        $name = $_POST["service"] ?? "";
        if (!is_string($name) || !Services::Has($name)) {
            return Response::UserError("That service doesn't exist");
        }
        // harmony service all is what starts them again, nothing does in dev
        if (FrameworkConfig::IsDev()) {
            return Response::UserError("Services can't be restarted from here in dev, harmony dev restarts them when their files change");
        }
        Bun::RestartServices($name);
        return new Response(true);
    }

    private function TaskRows()
    {
        $saved = [];
        $rows = Connection::execSimpleSelect("SELECT Tirian_Tasks.Task_Name, Tirian_Tasks.Last_Ran, Tirian_Tasks.Status,
                (SELECT Duration FROM Tirian_Task_Runs WHERE Tirian_Task_Runs.Task_Name = Tirian_Tasks.Task_Name
                    ORDER BY ID DESC LIMIT 1) AS Duration
            FROM Tirian_Tasks");
        foreach ($rows as $row) {
            $saved[$row["Task_Name"]] = $row;
        }

        $scheduled = TaskRunner::Scheduled();
        $deploy = TaskRunner::DeployTasks();
        $tasks = [];
        foreach (TaskRunner::Available() as $name => $class) {
            $frequency = $scheduled[$name] ?? null;
            $fast = TaskRunner::IsFast($frequency);
            $task = [
                "name" => $name,
                "frequency" => $frequency,
                "fast" => $fast,
                "onDeploy" => in_array($name, $deploy),
                "lastRan" => null,
                "duration" => null,
                "status" => "never",
            ];
            if (isset($saved[$name])) {
                $task["lastRan"] = strtotime($saved[$name]["Last_Ran"]);
                // only failures are saved for fast ones, so that's not how long the last run took
                if (!$fast) {
                    $task["duration"] = $this->Seconds($saved[$name]["Duration"]);
                }
                $task["status"] = $this->RealStatus($saved[$name]["Status"], TaskRunner::IsRunning($name));
            }
            $tasks[] = $task;
        }
        return $tasks;
    }

    // mysql hands numbers back as text when a query has no parameters
    private function Seconds($duration)
    {
        if ($duration === null) {
            return null;
        }
        return (float)$duration;
    }

    // a task that got killed never wrote how it ended
    private function RealStatus($status, $running)
    {
        if ($status == "running" && !$running) {
            return "died";
        }
        return $status;
    }
}
