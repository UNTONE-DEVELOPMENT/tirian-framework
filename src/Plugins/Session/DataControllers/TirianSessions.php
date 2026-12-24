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
