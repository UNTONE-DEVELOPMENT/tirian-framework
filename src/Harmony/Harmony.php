<?php

namespace Tirian\Harmony;

use Tirian\Internals\LocalFramework;
use Tirian\Registries\HarmonyCommands;
use Tirian\Utils\Utils;

class Harmony
{
    static function Find($command)
    {
        if ($command != "" && HarmonyCommands::Has($command)) {
            return HarmonyCommands::Get($command);
        }
        return null;
    }

    static function Run($command, $params)
    {
        $class = self::Find($command);
        if ($class === null) {
            if ($command != "") {
                echo "Unknown command '$command'\n\n";
            }
            self::Help();
            return 1;
        }

        $instance = new $class();
        return $instance->Run($params);
    }

    static function Help()
    {
        echo "Tirian harmony, commands:\n";
        $linked = LocalFramework::Target(Utils::GetRootPath());
        if ($linked !== null) {
            echo "(framework linked to $linked)\n";
        }
        $all = HarmonyCommands::GetAll();
        ksort($all);

        // padded to the longest name, so descriptions line up
        $width = 0;
        foreach ($all as $name => $class) {
            $width = max($width, strlen($name));
        }
        foreach ($all as $name => $class) {
            echo "  " . str_pad($name, $width + 2) . $class::$description . "\n";
        }
    }
}
