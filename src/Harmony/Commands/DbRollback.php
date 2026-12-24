<?php

namespace Tirian\Harmony\Commands;

use Tirian\Database\Phinx;
use Tirian\Harmony\HarmonyCommand;

class DbRollback extends HarmonyCommand
{
    public static $name = "db:rollback";
    public static $group = "Database";
    public static $flags = ["--target=<version>", "--date=<date>", "--dry-run"];
    public static $description = "roll back the last migration";
    public static $dangerous = true;

    function Run($params)
    {
        $options = Phinx::Options($params, ["target", "date", "dry-run"]);
        return Phinx::Run("rollback", $options);
    }
}
