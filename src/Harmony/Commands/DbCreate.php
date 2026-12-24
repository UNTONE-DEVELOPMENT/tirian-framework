<?php

namespace Tirian\Harmony\Commands;

use Phinx\Util\Util;
use Tirian\Database\Phinx;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Registries\Migrations;

class DbCreate extends HarmonyCommand
{
    public static $name = "db:create";
    public static $group = "Database";
    public static $usage = "<Name>";
    public static $description = "create an empty migration";

    function Run($params)
    {
        if (!isset($params[0])) {
            echo "Usage: db:create <Name>\n";
            return 1;
        }
        $name = self::ClassName($params);
        $folder = Migrations::Folders()[0];

        // phinx asks which folder when there are several, new ones always go in the site's
        $code = Phinx::Run("create", [
            "name" => $name,
            "--path" => $folder,
        ]);
        if ($code != 0) {
            return $code;
        }

        self::RenameCreated($folder, $name);
        return 0;
    }

    // phinx always writes 20261220010000_add_notes.php, site files are 20261220010000_AddNotes.php
    static function RenameCreated($folder, $name)
    {
        $snake = Util::toSnakeCase($name);
        foreach (scandir($folder) as $file) {
            if (!preg_match('/^(\d+)' . preg_quote($snake, "/") . '\.php$/', $file, $match)) {
                continue;
            }
            $to = $match[1] . "_" . $name . ".php";
            rename($folder . "/" . $file, $folder . "/" . $to);
            echo "Renamed to $to\n";
        }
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
