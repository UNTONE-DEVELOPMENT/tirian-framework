<?php

namespace Tirian\Plugins\CycloneAnalytics\DataControllers;

use Tirian\API\Response;
use Tirian\Data\DataController;
use Tirian\Database\Connection;

// saving and removing hits, what the admin page reads is in TirianCycloneStats
class TirianCyclone extends DataController
{
    const DELETE_BATCH = 10000;

    // the Tirian_Cyclone_Hits columns, with Type, Method, Host and Route instead of Route_ID
    static function Create($data)
    {
        $route = [$data["Type"], $data["Method"], $data["Host"], $data["Route"]];
        unset($data["Type"], $data["Method"], $data["Host"], $data["Route"]);

        $data["Route_ID"] = self::RouteID($route);
        Connection::insert("Tirian_Cyclone_Hits", $data);
        return new Response(true);
    }

    // today's salt as the content, the older ones are deleted when it's made
    static function Salt()
    {
        $day = gmdate("Y-m-d");
        $query = "SELECT Salt FROM Tirian_Cyclone_Salts WHERE Day = ?";
        $rows = Connection::execSelect($query, "s", [$day]);
        if (count($rows) == 0) {
            Connection::execOperation("INSERT IGNORE INTO Tirian_Cyclone_Salts (Day, Salt) VALUES (?, ?)", "ss", [$day, bin2hex(random_bytes(32))]);
            Connection::execOperation("DELETE FROM Tirian_Cyclone_Salts WHERE Day < ?", "s", [$day]);
            // another request might have made it first
            $rows = Connection::execSelect($query, "s", [$day]);
        }
        return new Response(true, "", $rows[0]["Salt"]);
    }

    // in batches so recording isn't stuck behind one huge delete
    static function DeleteBefore($time)
    {
        do {
            Connection::execOperation("DELETE FROM Tirian_Cyclone_Hits WHERE Time < ? LIMIT " . self::DELETE_BATCH, "i", [$time]);
            $left = Connection::execSelect("SELECT ID FROM Tirian_Cyclone_Hits WHERE Time < ? LIMIT 1", "i", [$time]);
        } while (count($left) > 0);
        return new Response(true);
    }

    static function ScrubUser($userId)
    {
        Connection::execOperation("DELETE FROM Tirian_Cyclone_Hits WHERE User_ID = ?", "s", [(string)$userId]);
    }

    private static function RouteID($route)
    {
        $query = "SELECT ID FROM Tirian_Cyclone_Routes WHERE Type = ? AND Method = ? AND Host = ? AND Route = ?";
        $rows = Connection::execSelect($query, "ssss", $route);
        if (count($rows) == 0) {
            Connection::execOperation("INSERT IGNORE INTO Tirian_Cyclone_Routes (Type, Method, Host, Route) VALUES (?, ?, ?, ?)", "ssss", $route);
            $rows = Connection::execSelect($query, "ssss", $route);
        }
        return (int)$rows[0]["ID"];
    }
}
