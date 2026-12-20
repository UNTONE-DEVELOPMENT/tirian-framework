<?php

namespace Tirian\Harmony\Commands;

use Tirian\Database\Phinx;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Registries\Migrations;

class DbCreate extends HarmonyCommand
{
    public static $name = "db:create";
    public static $description = "create an empty migration: db:create <Name>";

    function Run($params)
    {
        if (!isset($params[0])) {
            echo "Usage: db:create <Name>\n";
            return 1;
        }
        // phinx asks which folder when there are several, new ones always go in the site's
        return Phinx::Run("create", [
            "name" => self::ClassName($params),
            "--path" => Migrations::Folders()[0],
        ]);
    }

    // "add notes" and add_notes both become AddNotes, phinx wants a class name
    static function ClassName($params)
    {
        $words = preg_split('/[^a-zA-Z0-9]+/', implode(" ", $params));
        $name = "";
        foreach ($words as $word) {
            $name .= ucfirst($word);
        }
        return $name;
    }
}
