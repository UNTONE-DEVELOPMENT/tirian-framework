<?php

namespace Tirian\Plugins\Roles\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Plugins\Roles\Roles;

class RolesGive extends HarmonyCommand
{
    public static $name = "roles:give";
    public static $group = "Users";
    public static $usage = "<user id> <role key>";
    public static $description = "give a user a role";

    function Run($params)
    {
        if (count($params) != 2) {
            echo "Usage: roles:give <user id> <role key>\n";
            return 1;
        }

        Roles::Give($params[0], $params[1]);
        echo "User " . $params[0] . " has " . $params[1] . " now\n";
        return 0;
    }
}
