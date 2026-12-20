<?php

namespace Tirian\Database;

use Odan\Migration\Adapter\Database\MySqlSchemaAdapter;
use Odan\Migration\Command\GenerateCommand;
use PDO;
use Phinx\Config\Config;
use Phinx\Console\PhinxApplication;
use Phinx\Migration\Manager;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\NullOutput;
use Tirian\Config\FrameworkConfig;
use Tirian\Registries\Migrations;
use Tirian\Utils\Utils;

// runs phinx in-process, sites don't have a phinx.php
class Phinx
{
    const ENVIRONMENT = "tirian";

    static function Config()
    {
        $host = FrameworkConfig::Get("DB_HOST");
        $name = FrameworkConfig::Get("DB_NAME");
        if ($host == "" || $name == "") {
            throw new RuntimeException("Database is not configured, set DB_HOST, DB_USER, DB_PASS and DB_NAME in .env");
        }

        // db:create and db:generate need the site folder to exist
        $folders = Migrations::Folders();
        if (!is_dir($folders[0])) {
            mkdir($folders[0], 0775, true);
        }

        return new Config([
            "paths" => [
                "migrations" => $folders,
                "seeds" => Utils::GetDatabasePath() . "/seeds",
            ],
            "environments" => [
                "default_migration_table" => "System_Phinx",
                "default_environment" => self::ENVIRONMENT,
                self::ENVIRONMENT => [
                    "adapter" => "mysql",
                    "host" => $host,
                    "name" => $name,
                    "user" => FrameworkConfig::Get("DB_USER"),
                    "pass" => FrameworkConfig::Get("DB_PASS"),
                    "port" => 3306,
                    "charset" => "utf8mb4",
                    "collation" => "utf8mb4_unicode_ci",
                ],
            ],
            "version_order" => "creation",
            "migration_base_class" => Migration::class,
            "schema_file" => Utils::GetDatabasePath() . "/schema.php",
            "foreign_keys" => false,
            "ignore_tables" => Migrations::OwnedTables(),
        ]);
    }

    // runs a phinx command, options are symfony console style: ["--target" => "123"]
    static function Run($command, $options = [])
    {
        $app = new PhinxApplication();
        $app->setAutoExit(false);
        $app->add(new GenerateCommand());
        $instance = $app->find($command);
        $instance->setConfig(self::Config());

        if ($instance->getDefinition()->hasOption("environment")) {
            $options["--environment"] = self::ENVIRONMENT;
        }

        $input = new ArrayInput(array_merge(["command" => $command], $options));
        return $app->run($input, new ConsoleOutput());
    }

    // migrations that haven't run yet, version => name
    static function Pending()
    {
        $input = new ArrayInput([]);
        $manager = new Manager(self::Config(), $input, new NullOutput());

        $ran = $manager->getEnvironment(self::ENVIRONMENT)->getVersions();
        $pending = [];
        foreach ($manager->getMigrations(self::ENVIRONMENT) as $version => $migration) {
            if (in_array($version, $ran)) {
                continue;
            }
            $pending[$version] = $migration->getName();
        }
        return $pending;
    }

    // the database as it is now, without framework and plugin tables
    static function CurrentSchema()
    {
        $pdo = new PDO(
            "mysql:host=" . FrameworkConfig::Get("DB_HOST") . ";dbname=" . FrameworkConfig::Get("DB_NAME") . ";charset=utf8mb4",
            FrameworkConfig::Get("DB_USER"),
            FrameworkConfig::Get("DB_PASS")
        );
        $adapter = new MySqlSchemaAdapter($pdo, new NullOutput());
        $schema = $adapter->getSchema();

        foreach (Migrations::OwnedTables() as $table) {
            unset($schema["tables"][$table]);
        }
        return $schema;
    }

    // database/schema.php, what db:generate diffs against
    static function SavedSchema()
    {
        $file = Utils::GetDatabasePath() . "/schema.php";
        if (!file_exists($file)) {
            return [];
        }
        return include $file;
    }

    static function SaveSchema($schema)
    {
        $file = Utils::GetDatabasePath() . "/schema.php";
        file_put_contents($file, "<?php\n\nreturn " . var_export($schema, true) . ";");
    }

    // true when every change in the database is already in a migration
    static function SchemaInSync()
    {
        $saved = self::SavedSchema();
        $current = self::CurrentSchema();

        $savedTables = $saved["tables"] ?? [];
        $currentTables = $current["tables"] ?? [];
        return $savedTables == $currentTables;
    }

    // harmony params to phinx options: --target=123 and --dry-run
    static function Options($params, $allowed)
    {
        $options = [];
        foreach ($params as $param) {
            if (!str_starts_with($param, "--")) {
                throw new RuntimeException("Unknown argument '$param'");
            }

            $parts = explode("=", substr($param, 2), 2);
            if (!in_array($parts[0], $allowed)) {
                throw new RuntimeException("Unknown option --" . $parts[0] . ", allowed: --" . implode(", --", $allowed));
            }

            if (count($parts) == 1) {
                $options["--" . $parts[0]] = true;
            } else {
                $options["--" . $parts[0]] = $parts[1];
            }
        }
        return $options;
    }
}
