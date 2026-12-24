<?php

namespace Tirian\Plugins\Roles\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Plugins\Roles\Roles;

class RolesTake extends HarmonyCommand
{
    public static $name = "roles:take";
    public static $group = "Users";
    public static $usage = "<user id> <role key>";
    public static $description = "take a role from a user";

    function Run($params)
    {
        if (count($params) != 2) {
            echo "Usage: roles:take <user id> <role key>\n";
            return 1;
        }

        Roles::Take($params[0], $params[1]);
        echo "User " . $params[0] . " doesn't have " . $params[1] . " anymore\n";
        return 0;
    }
}
