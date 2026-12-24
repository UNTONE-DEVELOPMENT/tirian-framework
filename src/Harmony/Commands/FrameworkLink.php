<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Bun;
use Tirian\Internals\LocalFramework;
use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

class FrameworkLink extends HarmonyCommand
{
    public static $name = "framework:link";
    public static $group = "Framework";
    public static $usage = "[path]";
    public static $description = "use a local framework checkout instead of the installed one, ../tirian-framework by default";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $root = Utils::GetRootPath();
        $framework = dirname($root) . "/tirian-framework";
        if (isset($params[0]) && $params[0] != "") {
            $framework = $params[0];
        }

        // loaded before the framework files get swapped
        class_exists(Bun::class);
        class_exists(Shell::class);

        $missing = LocalFramework::Link($root, $framework);
        echo "Linked vendor/tirian/framework -> " . LocalFramework::Target($root) . "\n";

        if (count($missing) > 0) {
            echo "\nThe local framework needs packages this site doesn't have: " . implode(", ", $missing) . "\n";
            echo "They arrive with the next framework release, composer require them here until then\n";
        }
        Bun::InstallAfterSwitch();
        return 0;
    }
}
