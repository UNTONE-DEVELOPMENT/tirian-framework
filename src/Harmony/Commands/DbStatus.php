<?php

namespace Tirian\Harmony\Commands;

use Tirian\Database\Phinx;
use Tirian\Harmony\HarmonyCommand;

class DbStatus extends HarmonyCommand
{
    public static $name = "db:status";
    public static $group = "Database";
    public static $description = "list migrations and whether they ran";

    function Run($params)
    {
        Phinx::Run("status");

        // deploy reads this line
        echo count(Phinx::Pending()) . " pending\n";
        return 0;
    }
}
