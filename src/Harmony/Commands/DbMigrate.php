<?php

namespace Tirian\Harmony\Commands;

use Tirian\Config\FrameworkConfig;
use Tirian\Database\Phinx;
use Tirian\Database\ViewManager;
use Tirian\Harmony\HarmonyCommand;

class DbMigrate extends HarmonyCommand
{
    public static $name = "db:migrate";
    public static $group = "Database";
    public static $flags = ["--target=<version>", "--dry-run"];
    public static $description = "run pending migrations, then sync db views";

    function Run($params)
    {
        $options = Phinx::Options($params, ["target", "dry-run"]);
        if (isset($options["--dry-run"])) {
            return Phinx::Run("migrate", $options);
        }

        // only in dev, a deploy must not leave schema.php changed on the server
        $snapshot = FrameworkConfig::IsDev();
        $inSync = false;
        if ($snapshot) {
            $inSync = Phinx::SchemaInSync();
        }

        $code = Phinx::Run("migrate", $options);
        if ($code != 0) {
            return $code;
        }
        ViewManager::Sync();

        if ($snapshot && $inSync) {
            Phinx::SaveSchema(Phinx::CurrentSchema());
            echo "Updated database/schema.php\n";
        }
        if ($snapshot && !$inSync) {
            echo "The database has changes that aren't in a migration, so database/schema.php was left alone. Run db:generate <Name> to turn them into one\n";
        }
        return 0;
    }
}
