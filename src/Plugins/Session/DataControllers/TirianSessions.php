<?php

namespace Tirian\Plugins\Session\DataControllers;

use Tirian\API\DataController;
use Tirian\Database\Connection;

// every query on Tirian_Sessions, use Session for anything else
// Key is always the hash here, never what's in the cookie
class TirianSessions extends DataController
{
    static function Create($row)
    {
        Connection::insert("Tirian_Sessions", $row);
    }

    // the ones that haven't run out, in no particular order
    static function ForKeys($keys)
    {
        $placeholders = implode(", ", array_fill(0, count($keys), "?"));
        return Connection::execSelect(
            "SELECT `Key`, User_ID, Csrf, Expires, Last_Used FROM Tirian_Sessions WHERE `Key` IN ($placeholders) AND Expires > ?",
            str_repeat("s", count($keys) + 1),
            array_merge($keys, [date("Y-m-d H:i:s")])
        );
    }

    static function ForUser($userId)
    {
        return Connection::execSelect(
            "SELECT `Key` AS ID, IP, User_Agent, Date, Last_Used FROM Tirian_Sessions WHERE User_ID = ? AND Expires > ? ORDER BY Last_Used IS NULL, Last_Used DESC",
            "is",
            [$userId, date("Y-m-d H:i:s")]
        );
    }

    // null when none of these have one
    static function GetSos($keys)
    {
        $placeholders = implode(", ", array_fill(0, count($keys), "?"));
        $rows = Connection::execSelect(
            "SELECT Sos FROM Tirian_Sessions WHERE `Key` IN ($placeholders) AND Sos IS NOT NULL LIMIT 1",
            str_repeat("s", count($keys)),
            $keys
        );
        if (count($rows) == 0) {
            return null;
        }
        return $rows[0]["Sos"];
    }

    static function SetSos($keys, $sos)
    {
        $placeholders = implode(", ", array_fill(0, count($keys), "?"));
        Connection::execOperation(
            "UPDATE Tirian_Sessions SET Sos = ? WHERE `Key` IN ($placeholders)",
            str_repeat("s", count($keys) + 1),
            array_merge([$sos], $keys)
        );
    }

    static function ForSos($sos)
    {
        return Connection::execSelect(
            "SELECT `Key`, User_ID, Expires FROM Tirian_Sessions WHERE Sos = ? AND Expires > ?",
            "ss",
            [$sos, date("Y-m-d H:i:s")]
        );
    }

    static function SetLastUsed($key, $time, $ip, $userAgent)
    {
        Connection::execOperation(
            "UPDATE Tirian_Sessions SET Last_Used = ?, IP = ?, User_Agent = ? WHERE `Key` = ?",
            "ssss",
            [date("Y-m-d H:i:s", $time), $ip, $userAgent, $key]
        );
    }

    static function SetExpires($key, $time)
    {
        Connection::execOperation(
            "UPDATE Tirian_Sessions SET Expires = ? WHERE `Key` = ?",
            "ss",
            [date("Y-m-d H:i:s", $time), $key]
        );
    }

    static function Delete($key)
    {
        Connection::execOperation("DELETE FROM Tirian_Sessions WHERE `Key` = ?", "s", [$key]);
    }

    // only when it's this user's
    static function DeleteFor($userId, $key)
    {
        Connection::execOperation("DELETE FROM Tirian_Sessions WHERE `Key` = ? AND User_ID = ?", "si", [$key, $userId]);
    }

    static function DeleteExpired()
    {
        Connection::execOperation("DELETE FROM Tirian_Sessions WHERE Expires < ?", "s", [date("Y-m-d H:i:s")]);
    }

    static function ScrubUser($userId)
    {
        Connection::execOperation("DELETE FROM Tirian_Sessions WHERE User_ID = ?", "i", [$userId]);
    }
}
