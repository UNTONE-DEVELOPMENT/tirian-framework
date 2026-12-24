<?php

namespace Tirian\Plugins\Roles\DataControllers;

use Tirian\API\DataController;
use Tirian\Database\Connection;
use Tirian\Permissions;

// every query on Tirian_Roles and Tirian_Role_Assignments, use Roles for anything else
class TirianRoles extends DataController
{
    static function All()
    {
        return Connection::execSimpleSelect("SELECT ID, `Key`, Name, Short_Name, Colour FROM Tirian_Roles ORDER BY ID");
    }

    static function AllWithPermissions()
    {
        return Connection::execSimpleSelect(
            "SELECT `Key`, Name, Permissions, Blocked_Permissions,
            (SELECT COUNT(*) FROM Tirian_Role_Assignments WHERE Role_ID = Tirian_Roles.ID) AS Users
            FROM Tirian_Roles ORDER BY ID"
        );
    }

    // null when there's no role with that key
    static function Get($key)
    {
        $rows = Connection::execSelect("SELECT ID, `Key`, Name, Short_Name, Colour FROM Tirian_Roles WHERE `Key` = ?", "s", [$key]);
        if (count($rows) == 0) {
            return null;
        }
        return $rows[0];
    }

    // one row per user and role
    static function ForUsers($userIds)
    {
        $placeholders = implode(", ", array_fill(0, count($userIds), "?"));
        return Connection::execSelect(
            "SELECT Tirian_Role_Assignments.User_ID, Tirian_Roles.ID, Tirian_Roles.`Key`, Tirian_Roles.Name, Tirian_Roles.Short_Name, Tirian_Roles.Colour
            FROM Tirian_Role_Assignments
            JOIN Tirian_Roles ON Tirian_Roles.ID = Tirian_Role_Assignments.Role_ID
            WHERE Tirian_Role_Assignments.User_ID IN ($placeholders)
            ORDER BY Tirian_Roles.ID",
            str_repeat("i", count($userIds)),
            $userIds
        );
    }

    static function PermissionsFor($userId)
    {
        return Connection::execSelect(
            "SELECT Tirian_Roles.`Key`, Tirian_Roles.Permissions, Tirian_Roles.Blocked_Permissions
            FROM Tirian_Role_Assignments
            JOIN Tirian_Roles ON Tirian_Roles.ID = Tirian_Role_Assignments.Role_ID
            WHERE Tirian_Role_Assignments.User_ID = ?
            ORDER BY Tirian_Roles.ID",
            "i",
            [$userId]
        );
    }

    static function UserHas($userId, $key)
    {
        $rows = Connection::execSelect(
            "SELECT Tirian_Roles.ID FROM Tirian_Role_Assignments
            JOIN Tirian_Roles ON Tirian_Roles.ID = Tirian_Role_Assignments.Role_ID
            WHERE Tirian_Role_Assignments.User_ID = ? AND Tirian_Roles.`Key` = ?",
            "is",
            [$userId, $key]
        );
        return count($rows) > 0;
    }

    static function Give($userId, $roleId)
    {
        Connection::execOperation(
            "INSERT INTO Tirian_Role_Assignments (User_ID, Role_ID, Date) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE Role_ID = Role_ID",
            "iis",
            [$userId, $roleId, date("Y-m-d H:i:s")]
        );
    }

    static function Take($userId, $roleId)
    {
        Connection::execOperation("DELETE FROM Tirian_Role_Assignments WHERE User_ID = ? AND Role_ID = ?", "ii", [$userId, $roleId]);
    }

    static function ScrubUser($userId)
    {
        Connection::execOperation("DELETE FROM Tirian_Role_Assignments WHERE User_ID = ?", "i", [$userId]);
        Permissions::Forget($userId);
    }
}
