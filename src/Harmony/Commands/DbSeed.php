<?php

namespace Tirian\Harmony\Commands;

use Tirian\Database\Phinx;
use Tirian\Harmony\HarmonyCommand;

class DbSeed extends HarmonyCommand
{
    public static $name = "db:seed";
    public static $description = "run seeders from database/seeds [--seed=<Name>]";

    function Run($params)
    {
        $options = Phinx::Options($params, ["seed"]);

        // phinx takes a list of seeders
        if (isset($options["--seed"])) {
            $options["--seed"] = [$options["--seed"]];
        }
        return Phinx::Run("seed:run", $options);
    }
}
