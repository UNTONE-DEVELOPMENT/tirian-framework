<?php

namespace Tirian\Harmony\Commands;

use Tirian\Database\Phinx;
use Tirian\Harmony\HarmonyCommand;

class DbGenerate extends HarmonyCommand
{
    public static $name = "db:generate";
    public static $group = "Database";
    public static $usage = "<Name>";
    public static $description = "diff the database against database/schema.php and write a migration";

    function Run($params)
    {
        if (!isset($params[0])) {
            echo "Usage: db:generate <Name>\n";
            return 1;
        }

        // the migration is marked as ran and schema.php is updated, the db already looks like this
        return Phinx::Run("generate", [
            "--name" => DbCreate::ClassName($params),
            "--overwrite" => true,
        ]);
    }
}
