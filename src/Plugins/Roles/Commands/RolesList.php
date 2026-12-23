<?php

namespace Tirian\Plugins\Roles\Commands;

use Tirian\Database\Connection;
use Tirian\Harmony\HarmonyCommand;

class RolesList extends HarmonyCommand
{
    public static $name = "roles:list";
    public static $description = "list every role, how many users have it and what it can do";

    function Run($params)
    {
        $roles = Connection::execSimpleSelect(
            "SELECT `Key`, Name, Permissions, Blocked_Permissions,
            (SELECT COUNT(*) FROM Tirian_Role_Assignments WHERE Role_ID = Tirian_Roles.ID) AS Users
            FROM Tirian_Roles ORDER BY ID"
        );

        foreach ($roles as $role) {
            echo $role["Key"] . " (" . $role["Name"] . "), users: " . $role["Users"] . "\n";
            echo "  allowed: " . $role["Permissions"] . "\n";
            echo "  blocked: " . $role["Blocked_Permissions"] . "\n";
        }
        return 0;
    }
}
