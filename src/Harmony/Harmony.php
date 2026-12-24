<?php

namespace Tirian\Harmony;

use Tirian\Internals\LocalFramework;
use Tirian\Registries\HarmonyCommands;
use Tirian\Utils\Utils;

class Harmony
{
    const BOLD = "1";
    const RED = "91";
    const CYAN = "96";
    const GREY = "90";

    // order in the command list, groups that aren't here come last
    const GROUPS = [
        "Development",
        "Database",
        "Tasks and services",
        "Release",
        "Config",
        "Framework",
        "Users",
        "Translations",
        "Site",
    ];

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
        echo self::Color("Tirian harmony", self::BOLD) . "\n";
        $linked = LocalFramework::Target(Utils::GetRootPath());
        if ($linked !== null) {
            echo self::Color("framework linked to $linked", self::GREY) . "\n";
        }
        $all = HarmonyCommands::GetAll();
        ksort($all);

        // padded to the longest name and usage, so descriptions line up
        $width = 0;
        $groups = array_fill_keys(self::GROUPS, []);
        foreach ($all as $name => $class) {
            $width = max($width, strlen($name . " " . $class::$usage));
            $groups[$class::$group][$name] = $class;
        }

        foreach ($groups as $group => $commands) {
            if (count($commands) == 0) {
                continue;
            }
            echo "\n" . self::Color($group, self::BOLD) . "\n";
            foreach ($commands as $name => $class) {
                self::PrintCommand($name, $class, $width);
            }
        }
    }

    private static function PrintCommand($name, $class, $width)
    {
        // padded before it's coloured, the codes would count as length
        $usage = str_pad($class::$usage, $width - strlen($name . " "));
        $color = self::CYAN;
        if ($class::$dangerous) {
            $color = self::RED;
        }
        echo "  " . self::Color($name, $color) . " " . self::Color($usage, self::GREY) . "  " . $class::$description . "\n";
        if (count($class::$flags) > 0) {
            echo "    " . self::Color(implode("  ", $class::$flags), self::GREY) . "\n";
        }
    }

    // plain when piped
    private static function Color($text, $code)
    {
        if (!stream_isatty(STDOUT)) {
            return $text;
        }
        return "\033[" . $code . "m" . $text . "\033[0m";
    }
}
