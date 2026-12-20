<?php

namespace Tirian\Harmony\Commands;

use Tirian\Database\Phinx;
use Tirian\Harmony\HarmonyCommand;

class DbRollback extends HarmonyCommand
{
    public static $name = "db:rollback";
    public static $description = "roll back the last migration [--target=<version>] [--dry-run]";

    function Run($params)
    {
        $options = Phinx::Options($params, ["target", "date", "dry-run"]);
        return Phinx::Run("rollback", $options);
    }
}
