<?php

namespace Tirian\Plugins\Roles\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Plugins\Roles\DataControllers\TirianRoles;

class RolesList extends HarmonyCommand
{
    public static $name = "roles:list";
    public static $group = "Users";
    public static $description = "list every role, how many users have it and what it can do";

    function Run($params)
    {
        $roles = TirianRoles::AllWithPermissions();
        foreach ($roles as $role) {
            echo $role["Key"] . " (" . $role["Name"] . "), users: " . $role["Users"] . "\n";
            echo "  allowed: " . $role["Permissions"] . "\n";
            echo "  blocked: " . $role["Blocked_Permissions"] . "\n";
        }
        return 0;
    }
}
