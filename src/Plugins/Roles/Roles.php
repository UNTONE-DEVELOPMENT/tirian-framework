<?php

namespace Tirian\Plugins\Roles;

use RuntimeException;
use Tirian\Permissions;
use Tirian\Plugin;
use Tirian\Plugins\Roles\DataControllers\TirianRoles;
use Tirian\Registries\DataControllers;
use Tirian\Registries\HarmonyCommands;
use Tirian\Registries\Migrations;

// roles are rows in Tirian_Roles, every site has its own next to SuperAdmin and Banned
// what comes back here is fine to show to anyone, only RolesProvider reads the permissions
class Roles extends Plugin
{
    function Register()
    {
        $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\Roles\\DataControllers");
        $this->AddRoot(HarmonyCommands::class, __DIR__ . "/Commands", "Tirian\\Plugins\\Roles\\Commands");
        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        Migrations::OwnTables(["Tirian_Roles", "Tirian_Role_Assignments"]);

        Permissions::AddProvider(new RolesProvider());
    }

    // every role: ID, Key, Name, Short_Name, Colour
    static function All()
    {
        self::Instance();
        return TirianRoles::All();
    }

    // null when there's no role with that key
    static function Get($key)
    {
        self::Instance();
        return TirianRoles::Get($key);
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

        $rows = TirianRoles::ForUsers(array_keys($users));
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
        return TirianRoles::UserHas($userId, $key);
    }

    // nothing here checks who's asking, that's up to the page. fine when they already have it
    static function Give($userId, $key)
    {
        $role = self::RoleToChange($userId, $key);
        TirianRoles::Give($userId, $role["ID"]);
        Permissions::Forget($userId);
    }

    static function Take($userId, $key)
    {
        $role = self::RoleToChange($userId, $key);
        TirianRoles::Take($userId, $role["ID"]);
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
