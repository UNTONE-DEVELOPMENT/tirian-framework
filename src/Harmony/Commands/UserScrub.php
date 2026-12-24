<?php

namespace Tirian\Harmony\Commands;

use Throwable;
use Tirian\Config\FrameworkConfig;
use Tirian\Database\Connection;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Registries\DataControllers;

class UserScrub extends HarmonyCommand
{
    public static $name = "user:scrub";
    public static $group = "Users";
    public static $usage = "<user id>";
    public static $flags = ["--yes"];
    public static $description = "delete everything a user has done, only in dev";
    public static $dangerous = true;

    function Run($params)
    {
        $yes = in_array("--yes", $params, true);
        $params = array_values(array_diff($params, ["--yes"]));
        if (count($params) != 1 || !ctype_digit($params[0])) {
            echo "Usage: user:scrub <user id> [--yes]\n";
            return 1;
        }
        $userId = (int)$params[0];

        if (!FrameworkConfig::IsDev()) {
            echo "user:scrub only works with DEV=true\n";
            return 1;
        }

        $controllers = [];
        foreach (DataControllers::GetAll() as $name => $class) {
            if (method_exists($class, "ScrubUser")) {
                $controllers[$name] = $class;
            }
        }
        if (count($controllers) == 0) {
            echo "No data controller has a ScrubUser\n";
            return 1;
        }

        if (!$yes && !$this->Confirm($userId, array_keys($controllers))) {
            echo "Nothing was changed\n";
            return 1;
        }

        // all of it or nothing
        $connection = Connection::getConnection();
        $connection->begin_transaction();
        try {
            foreach ($controllers as $name => $class) {
                $class::ScrubUser($userId);
                echo "Scrubbed $name\n";
            }
            $connection->commit();
        } catch (Throwable $e) {
            $connection->rollback();
            echo "Something went wrong, the database is back to how it was\n";
            throw $e;
        }

        $this->ShowLeft($userId);
        return 0;
    }

    private function Confirm($userId, $names)
    {
        echo "This deletes what user $userId has in " . FrameworkConfig::Get("DB_NAME") . " on " . FrameworkConfig::Get("DB_HOST") . ", there's no way back\n";
        echo "Data controllers: " . implode(", ", $names) . "\n";
        echo "Type yes to go on: ";
        return trim((string)fgets(STDIN)) == "yes";
    }

    // finds tables nobody wrote a ScrubUser for, some can be left on purpose
    private function ShowLeft($userId)
    {
        $columns = Connection::execSimpleSelect(
            "SELECT COLUMNS.TABLE_NAME AS Table_Name, COLUMNS.COLUMN_NAME AS Column_Name
            FROM information_schema.COLUMNS
            JOIN information_schema.TABLES ON TABLES.TABLE_SCHEMA = COLUMNS.TABLE_SCHEMA AND TABLES.TABLE_NAME = COLUMNS.TABLE_NAME
            WHERE COLUMNS.TABLE_SCHEMA = DATABASE() AND TABLES.TABLE_TYPE = 'BASE TABLE' AND COLUMNS.COLUMN_NAME LIKE '%User\\_ID'
            ORDER BY COLUMNS.TABLE_NAME, COLUMNS.COLUMN_NAME"
        );

        $left = [];
        foreach ($columns as $column) {
            $table = str_replace("`", "``", $column["Table_Name"]);
            $name = str_replace("`", "``", $column["Column_Name"]);
            $rows = Connection::execSelect("SELECT COUNT(*) AS Count FROM `$table` WHERE `$name` = ?", "s", [(string)$userId]);
            if ($rows[0]["Count"] > 0) {
                $left[] = "  " . $column["Table_Name"] . "." . $column["Column_Name"] . ": " . $rows[0]["Count"];
            }
        }

        if (count($left) == 0) {
            echo "Nothing left of user $userId\n";
            return;
        }
        echo "User $userId is still in these, rows each:\n" . implode("\n", $left) . "\n";
    }
}
