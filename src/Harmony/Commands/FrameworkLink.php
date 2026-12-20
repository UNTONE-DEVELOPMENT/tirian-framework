<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\LocalFramework;
use Tirian\Utils\Utils;

class FrameworkLink extends HarmonyCommand
{
    public static $name = "framework:link";
    public static $description = "use a local framework checkout instead of the installed one: framework:link [path, default ../tirian-framework]";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $root = Utils::GetRootPath();
        $framework = dirname($root) . "/tirian-framework";
        if (isset($params[0]) && $params[0] != "") {
            $framework = $params[0];
        }

        $missing = LocalFramework::Link($root, $framework);
        echo "Linked vendor/tirian/framework -> " . LocalFramework::Target($root) . "\n";

        if (count($missing) > 0) {
            echo "\nThe local framework needs packages this site doesn't have: " . implode(", ", $missing) . "\n";
            echo "They arrive with the next framework release, composer require them here until then\n";
        }
        return 0;
    }
}
