<?php

namespace Tirian\Database;

use RuntimeException;
use Tirian\Config\Project;
use Tirian\Objects\DataObject;
use Tirian\Registries\DataObjects;
use Tirian\Registries\DbViews;

class ViewManager
{
    // creates every view, then drops DYN_, ACT_ and OBJ_ views that no longer exist
    static function Sync()
    {
        $synced = [];

        // soft delete views first, DYN_ views may select from them
        foreach (self::SoftDeleteTables() as $table) {
            $name = "ACT_" . $table;
            self::Create($name, "SELECT * FROM `" . $table . "` WHERE `Deleted` IS NULL");
            $synced[] = $name;
        }

        $views = self::Load();
        foreach (self::Sort($views) as $key) {
            $name = "DYN_" . $key;
            self::Create($name, $views[$key]->Select());
            $synced[] = $name;
        }

        // data objects last, they can use all of the others
        foreach (DataObjects::GetAll() as $class) {
            if (!is_subclass_of($class, DataObject::class)) {
                throw new RuntimeException("$class has to extend Tirian\\Objects\\DataObject");
            }
            $name = $class::ViewName();
            self::Create($name, (new $class())->Select());
            $synced[] = $name;
        }

        $existing = Connection::execSimpleSelect("SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE 'DYN\\_%' OR TABLE_NAME LIKE 'ACT\\_%' OR TABLE_NAME LIKE 'OBJ\\_%')");
        foreach ($existing as $row) {
            $name = $row["TABLE_NAME"];
            if (in_array($name, $synced)) {
                continue;
            }
            Connection::execSimpleOperation("DROP VIEW `" . $name . "`");
            echo "Dropped old view $name\n";
        }

        echo count($synced) . " view(s) synced\n";
    }

    private static function SoftDeleteTables()
    {
        $tables = Project::Json("database.softDelete", []);
        if (!is_array($tables)) {
            throw new RuntimeException("tirian.json database.softDelete has to be a list of table names");
        }
        return $tables;
    }

    // key => instance
    private static function Load()
    {
        $views = [];
        foreach (DbViews::GetAll() as $key => $class) {
            if (!is_subclass_of($class, View::class)) {
                throw new RuntimeException("$class has to extend Tirian\\Database\\View");
            }
            $view = new $class();
            if (trim($view->Select()) == "") {
                throw new RuntimeException("$class has an empty Select()");
            }
            $views[$key] = $view;
        }
        return $views;
    }

    // dependencies before the views that need them
    private static function Sort($views)
    {
        $sorted = [];
        $done = [];
        $visiting = [];

        $visit = function ($key) use (&$visit, &$views, &$sorted, &$done, &$visiting) {
            if (isset($done[$key])) {
                return;
            }
            if (isset($visiting[$key])) {
                throw new RuntimeException("Views require each other in a loop at $key");
            }
            if (!isset($views[$key])) {
                throw new RuntimeException("A view requires $key, but there is no site/Database/Views/$key.php");
            }

            $visiting[$key] = true;
            foreach ($views[$key]->requires as $required) {
                $visit($required);
            }
            unset($visiting[$key]);

            $done[$key] = true;
            $sorted[] = $key;
        };

        foreach (array_keys($views) as $key) {
            $visit($key);
        }
        return $sorted;
    }

    private static function Create($name, $select)
    {
        Connection::execSimpleOperation("CREATE OR REPLACE VIEW `" . $name . "` AS " . $select);
        echo "Synced view $name\n";
    }
}
