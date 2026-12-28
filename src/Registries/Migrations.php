<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

// migration folders, phinx reads the files itself
class Migrations extends FileRegistry
{
    // tables owned by framework and plugin migrations, db:generate leaves them out
    private static $tables = ["Tirian_Phinx", "Tirian_Tasks", "Tirian_Task_Runs", "Tirian_User_Agents"];

    protected static function FrameworkRoot()
    {
        return [Utils::GetFrameworkPath() . "/Database/migrations", null];
    }

    protected static function DefaultRoots()
    {
        return [[Utils::GetDatabasePath() . "/Migrations", null]];
    }

    // site folders come first, db:create and db:generate write into the first one
    static function Folders()
    {
        $folders = [];
        foreach (static::SiteRoots() as $root) {
            $folders[] = $root[0];
        }

        foreach (static::Roots() as $root) {
            if (in_array($root[0], $folders)) {
                continue;
            }
            if (!is_dir($root[0])) {
                continue;
            }
            $folders[] = $root[0];
        }
        return $folders;
    }

    static function OwnTables($tables)
    {
        foreach ($tables as $table) {
            if (!in_array($table, self::$tables)) {
                self::$tables[] = $table;
            }
        }
    }

    static function OwnedTables()
    {
        return self::$tables;
    }
}
