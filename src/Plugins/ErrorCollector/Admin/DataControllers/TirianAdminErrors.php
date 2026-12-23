<?php

namespace Tirian\Plugins\ErrorCollector\Admin\DataControllers;

use Tirian\API\API;
use Tirian\API\DataController;
use Tirian\API\Response;
use Tirian\Database\Connection;

// /api/tirian_admin_errors/...
class TirianAdminErrors extends DataController
{
    const ROUTE = ["tirianAdmin"];
    const STATUSES = ["open", "resolved", "ignored"];

    #[API(method: 'POST', path: 'list', route: self::ROUTE)]
    function List()
    {
        $status = $_POST["status"] ?? "open";
        if (!in_array($status, self::STATUSES, true)) {
            return Response::UserError("That status doesn't exist");
        }

        $rows = Connection::execSelect("SELECT * FROM Tirian_Errors WHERE Status = ? ORDER BY Last_Seen DESC LIMIT 100", "s", [$status]);
        $errors = [];
        foreach ($rows as $row) {
            $errors[] = $this->Format($row);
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
        $error["events"] = [];
        $events = Connection::execSelect("SELECT * FROM Tirian_Error_Events WHERE Error_ID = ? ORDER BY ID DESC LIMIT 50", "i", [$id]);
        foreach ($events as $event) {
            $error["events"][] = [
                "seen" => (int)$event["Seen"],
                "url" => $event["URL"],
                "method" => $event["Method"],
                "user" => $event["User_ID"],
                "userAgent" => $event["User_Agent"],
                "trace" => $event["Trace"],
            ];
        }
        return $error;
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

    private function Format($row)
    {
        return [
            "id" => (int)$row["ID"],
            "kind" => $row["Kind"],
            "type" => $row["Type"],
            "message" => $row["Message"],
            "file" => $row["File"],
            "line" => (int)$row["Line"],
            "times" => (int)$row["Times"],
            "firstSeen" => (int)$row["First_Seen"],
            "lastSeen" => (int)$row["Last_Seen"],
            "status" => $row["Status"],
        ];
    }
}
