<?php

namespace Tirian\Plugins\Roles;

use RuntimeException;
use Tirian\Database\Connection;
use Tirian\Permissions;
use Tirian\Plugin;
use Tirian\Registries\HarmonyCommands;
use Tirian\Registries\Migrations;

// roles are rows in Tirian_Roles, every site has its own next to SuperAdmin and Banned
// what comes back here is fine to show to anyone, only RolesProvider reads the permissions
class Roles extends Plugin
{
    function Register()
    {
        $this->AddRoot(HarmonyCommands::class, __DIR__ . "/Commands", "Tirian\\Plugins\\Roles\\Commands");
        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        Migrations::OwnTables(["Tirian_Roles", "Tirian_Role_Assignments"]);

        Permissions::AddProvider(new RolesProvider());
    }

    // every role: ID, Key, Name, Short_Name, Colour
    static function All()
    {
        self::Instance();
        return Connection::execSimpleSelect("SELECT ID, `Key`, Name, Short_Name, Colour FROM Tirian_Roles ORDER BY ID");
    }

    // null when there's no role with that key
    static function Get($key)
    {
        self::Instance();
        $rows = Connection::execSelect("SELECT ID, `Key`, Name, Short_Name, Colour FROM Tirian_Roles WHERE `Key` = ?", "s", [$key]);
        if (count($rows) == 0) {
            return null;
        }
        return $rows[0];
    }

    // the roles one user has
    static function For($userId)
    {
        return self::ForUsers([$userId])[$userId];
    }

    // user id => roles, in one query. everyone asked for is in there, with [] when they have none
    static function ForUsers($userIds)
    {
        self::Instance();
        if (count($userIds) == 0) {
            return [];
        }

        $users = [];
        foreach ($userIds as $userId) {
            $users[$userId] = [];
        }

        $ids = array_keys($users);
        $placeholders = implode(", ", array_fill(0, count($ids), "?"));
        $rows = Connection::execSelect(
            "SELECT Tirian_Role_Assignments.User_ID, Tirian_Roles.ID, Tirian_Roles.`Key`, Tirian_Roles.Name, Tirian_Roles.Short_Name, Tirian_Roles.Colour
            FROM Tirian_Role_Assignments
            JOIN Tirian_Roles ON Tirian_Roles.ID = Tirian_Role_Assignments.Role_ID
            WHERE Tirian_Role_Assignments.User_ID IN ($placeholders)
            ORDER BY Tirian_Roles.ID",
            str_repeat("i", count($ids)),
            $ids
        );

        foreach ($rows as $row) {
            $userId = $row["User_ID"];
            unset($row["User_ID"]);
            $users[$userId][] = $row;
        }
        return $users;
    }

    static function UserHas($userId, $key)
    {
        self::Instance();
        $rows = Connection::execSelect(
            "SELECT Tirian_Roles.ID FROM Tirian_Role_Assignments
            JOIN Tirian_Roles ON Tirian_Roles.ID = Tirian_Role_Assignments.Role_ID
            WHERE Tirian_Role_Assignments.User_ID = ? AND Tirian_Roles.`Key` = ?",
            "is",
            [$userId, $key]
        );
        return count($rows) > 0;
    }

    // nothing here checks who's asking, that's up to the page. fine when they already have it
    static function Give($userId, $key)
    {
        $role = self::RoleToChange($userId, $key);
        Connection::execOperation(
            "INSERT INTO Tirian_Role_Assignments (User_ID, Role_ID, Date) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE Role_ID = Role_ID",
            "iis",
            [$userId, $role["ID"], date("Y-m-d H:i:s")]
        );
        Permissions::Forget($userId);
    }

    static function Take($userId, $key)
    {
        $role = self::RoleToChange($userId, $key);
        Connection::execOperation("DELETE FROM Tirian_Role_Assignments WHERE User_ID = ? AND Role_ID = ?", "ii", [$userId, $role["ID"]]);
        Permissions::Forget($userId);
    }

    // a typo in the key or the id shouldn't quietly do nothing
    private static function RoleToChange($userId, $key)
    {
        if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
            throw new RuntimeException("Roles need a numeric user id");
        }
        $role = self::Get($key);
        if ($role === null) {
            throw new RuntimeException("There's no role '$key', ./harmony roles:list shows them");
        }
        return $role;
    }
}
