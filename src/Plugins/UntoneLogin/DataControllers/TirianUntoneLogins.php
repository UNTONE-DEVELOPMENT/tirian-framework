<?php

namespace Tirian\Plugins\UntoneLogin\DataControllers;

use Tirian\API\DataController;
use Tirian\Database\Connection;

// every query on Tirian_Untone_Logins, use UntoneLogin for anything else
// Key is always the hash here, never what's in the cookie
class TirianUntoneLogins extends DataController
{
    static function Create($key, $token, $accounts, $expires)
    {
        Connection::insert("Tirian_Untone_Logins", [
            "Key" => $key,
            "Token" => $token,
            "Accounts" => json_encode($accounts),
            "Checked" => date("Y-m-d H:i:s"),
            "Expires" => date("Y-m-d H:i:s", $expires),
        ]);
    }

    // null when it doesn't exist or ran out
    static function Get($key)
    {
        $rows = Connection::execSelect(
            "SELECT * FROM Tirian_Untone_Logins WHERE `Key` = ? AND Expires > ?",
            "ss",
            [$key, date("Y-m-d H:i:s")]
        );
        if (count($rows) == 0) {
            return null;
        }
        $rows[0]["Accounts"] = json_decode($rows[0]["Accounts"], true) ?? [];
        return $rows[0];
    }

    static function SetChecked($key)
    {
        Connection::execOperation("UPDATE Tirian_Untone_Logins SET Checked = ? WHERE `Key` = ?", "ss", [date("Y-m-d H:i:s"), $key]);
    }

    static function SetAccounts($key, $accounts)
    {
        Connection::execOperation("UPDATE Tirian_Untone_Logins SET Accounts = ? WHERE `Key` = ?", "ss", [json_encode($accounts), $key]);
    }

    static function SetExpires($key, $time)
    {
        Connection::execOperation("UPDATE Tirian_Untone_Logins SET Expires = ? WHERE `Key` = ?", "ss", [date("Y-m-d H:i:s", $time), $key]);
    }

    static function Delete($key)
    {
        Connection::execOperation("DELETE FROM Tirian_Untone_Logins WHERE `Key` = ?", "s", [$key]);
    }

    static function DeleteExpired()
    {
        Connection::execOperation("DELETE FROM Tirian_Untone_Logins WHERE Expires < ?", "s", [date("Y-m-d H:i:s")]);
    }
}
