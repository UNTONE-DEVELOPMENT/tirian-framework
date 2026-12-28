<?php

namespace Tirian\Plugins\ErrorCollector\Admin\DataControllers;

use Tirian\API\API;
use Tirian\API\DataController;
use Tirian\API\Response;
use Tirian\Database\Connection;
use Tirian\DataControllers\TirianUserAgents;

// /api/tirian_admin_errors/...
class TirianAdminErrors extends DataController
{
    const ROUTE = ["tirianAdmin"];
    const STATUSES = ["open", "resolved", "ignored"];
    const EVENTS_PER_PAGE = 50;

    #[API(method: 'POST', path: 'list', route: self::ROUTE)]
    function List()
    {
        $status = $_POST["status"] ?? "open";
        if (!in_array($status, self::STATUSES, true)) {
            return Response::UserError("That status doesn't exist");
        }

        // hiding bots goes by when a person last had it, so ones only bots had have no Shown_Seen
        $bots = $this->BotFilter();
        $rows = Connection::execSelect("SELECT Tirian_Errors.*,
                (SELECT MAX(Seen) FROM Tirian_Error_Events WHERE Error_ID = Tirian_Errors.ID $bots) AS Shown_Seen
            FROM Tirian_Errors WHERE Status = ? HAVING Shown_Seen IS NOT NULL ORDER BY Shown_Seen DESC LIMIT 100", "s", [$status]);
        if (count($rows) == 0) {
            return [];
        }

        $ids = implode(",", array_map("intval", array_column($rows, "ID")));
        $counts = Connection::execSelect("SELECT Error_ID, COUNT(*) AS Times, SUM(Is_Bot) AS Bot_Times
            FROM Tirian_Error_Events WHERE Error_ID IN ($ids) $bots GROUP BY Error_ID", "", []);
        $counts = array_column($counts, null, "Error_ID");

        $errors = [];
        foreach ($rows as $row) {
            $error = $this->Format($row);
            $error["lastSeen"] = (int)$row["Shown_Seen"];
            $error["times"] = (int)($counts[$row["ID"]]["Times"] ?? 0);
            $error["botTimes"] = (int)($counts[$row["ID"]]["Bot_Times"] ?? 0);
            $errors[] = $error;
        }
        return $errors;
    }

    #[API(method: 'POST', path: 'get', route: self::ROUTE)]
    function Get()
    {
        $id = (int)($_POST["id"] ?? 0);
        $rows = Connection::execSelect("SELECT * FROM Tirian_Errors WHERE ID = ?", "i", [$id]);
        if (count($rows) == 0) {
            return Response::UserError("That error doesn't exist");
        }

        $error = $this->Format($rows[0]);
        $error["events"] = $this->GetEvents($id);

        // anyone can send errors with made up ones, so there's a limit
        $bots = $this->BotFilter();
        $userAgents = Connection::execSelect("SELECT User_Agent, COUNT(*) AS Times FROM Tirian_Error_Events WHERE Error_ID = ? AND User_Agent != '' $bots
            GROUP BY User_Agent ORDER BY MAX(ID) DESC LIMIT 200", "i", [$id]);
        $error["userAgents"] = array_column($userAgents, "User_Agent");

        $parsed = TirianUserAgents::GetMany($error["userAgents"])->content;
        $error["browsers"] = $this->CountBy($userAgents, $parsed, "browser");
        $error["systems"] = $this->CountBy($userAgents, $parsed, "os");
        return $error;
    }

    // the ones older than 'before'
    #[API(method: 'POST', path: 'events', route: self::ROUTE)]
    function Events()
    {
        return $this->GetEvents((int)($_POST["id"] ?? 0), (int)($_POST["before"] ?? 0));
    }

    // the service notices and updates the discord message
    #[API(method: 'POST', path: 'set_status', route: self::ROUTE)]
    function SetStatus()
    {
        $status = $_POST["status"] ?? "";
        if (!in_array($status, self::STATUSES, true)) {
            return Response::UserError("That status doesn't exist");
        }
        Connection::execOperation("UPDATE Tirian_Errors SET Status = ? WHERE ID = ?", "si", [$status, (int)($_POST["id"] ?? 0)]);
        return new Response(true);
    }

    private function BotFilter()
    {
        if (empty($_POST["hideBots"])) {
            return "";
        }
        return "AND Is_Bot = 0";
    }

    private function GetEvents($id, $before = PHP_INT_MAX)
    {
        $bots = $this->BotFilter();
        $rows = Connection::execSelect("SELECT Tirian_Error_Events.*, Tirian_Error_Traces.Trace FROM Tirian_Error_Events
            LEFT JOIN Tirian_Error_Traces ON Tirian_Error_Traces.ID = Tirian_Error_Events.Trace_ID
            WHERE Error_ID = ? AND Tirian_Error_Events.ID < ? $bots
            ORDER BY Tirian_Error_Events.ID DESC LIMIT " . self::EVENTS_PER_PAGE, "ii", [$id, $before]);

        $parsed = TirianUserAgents::GetMany(array_diff(array_column($rows, "User_Agent"), [""]))->content;

        $events = [];
        foreach ($rows as $row) {
            $agent = $parsed[$row["User_Agent"]] ?? [];
            $events[] = [
                "id" => (int)$row["ID"],
                "seen" => (int)$row["Seen"],
                "url" => $row["URL"],
                "method" => $row["Method"],
                "user" => $row["User_ID"],
                "userAgent" => $row["User_Agent"],
                "browser" => $agent["browser"] ?? "",
                "version" => $agent["version"] ?? "",
                "os" => $agent["os"] ?? "",
                "device" => $agent["device"] ?? "",
                "bot" => (bool)$row["Is_Bot"],
                "trace" => $row["Trace"] ?? "",
            ];
        }
        return $events;
    }

    // [name, times] for the browser or os, most first
    private function CountBy($userAgents, $parsed, $key)
    {
        $counts = [];
        foreach ($userAgents as $row) {
            $name = $parsed[$row["User_Agent"]][$key];
            if ($name == "") {
                $name = "Unknown";
            }
            if (!isset($counts[$name])) {
                $counts[$name] = 0;
            }
            $counts[$name] += (int)$row["Times"];
        }
        arsort($counts);

        $list = [];
        foreach ($counts as $name => $times) {
            $list[] = ["name" => $name, "times" => $times];
        }
        return $list;
    }

    private function Format($row)
    {
        return [
            "id" => (int)$row["ID"],
            "kind" => $row["Kind"],
            "type" => $row["Type"],
            "message" => $row["Message"],
            "file" => $row["File"],
            "line" => (int)$row["Line"],
            "firstSeen" => (int)$row["First_Seen"],
            "status" => $row["Status"],
        ];
    }
}
