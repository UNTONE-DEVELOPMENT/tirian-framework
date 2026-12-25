<?php

namespace Tirian\Plugins\Registration\DataControllers;

use Tirian\API\DataController;
use Tirian\Database\Connection;

// every query on Tirian_User_Registrations, use Registration for anything else
// Token is always the hash here, never what's in the cookie
class TirianUserRegistrations extends DataController
{
    // one per user, starting over replaces the old one
    static function Create($userId, $username, $token, $expires)
    {
        Connection::execOperation(
            "REPLACE INTO Tirian_User_Registrations (User_ID, Username, Token, Expires) VALUES (?, ?, ?, ?)",
            "isss",
            [$userId, $username, $token, date("Y-m-d H:i:s", $expires)]
        );
    }

    // null when it doesn't exist or ran out
    static function Get($token)
    {
        $rows = Connection::execSelect(
            "SELECT User_ID, Username, Expires FROM Tirian_User_Registrations WHERE Token = ? AND Expires > ?",
            "ss",
            [$token, date("Y-m-d H:i:s")]
        );
        if (count($rows) == 0) {
            return null;
        }
        return $rows[0];
    }

    static function Delete($token)
    {
        Connection::execOperation("DELETE FROM Tirian_User_Registrations WHERE Token = ?", "s", [$token]);
    }

    static function DeleteExpired()
    {
        Connection::execOperation("DELETE FROM Tirian_User_Registrations WHERE Expires < ?", "s", [date("Y-m-d H:i:s")]);
    }

    static function ScrubUser($userId)
    {
        Connection::execOperation("DELETE FROM Tirian_User_Registrations WHERE User_ID = ?", "i", [$userId]);
    }
}
