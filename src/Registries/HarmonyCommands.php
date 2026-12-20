<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class HarmonyCommands extends FileRegistry
{
    protected static function FrameworkRoot()
    {
        return [Utils::GetFrameworkPath() . "/Harmony/Commands", "Tirian\\Harmony\\Commands"];
    }

    protected static function ExtRoot()
    {
        return [Utils::GetCustomPath() . "/HarmonyCommands", "TirianExt\\HarmonyCommands"];
    }

    protected static function DefaultRoots()
    {
        return [[Utils::GetSrcPath() . "/HarmonyCommands", "App\\HarmonyCommands"]];
    }

    // commands are named by their $name, or the lowercase class name
    protected static function Entry($file, $root)
    {
        $class = static::ClassFor($file, $root);
        $name = $class::$name;
        if ($name == "") {
            $name = strtolower(basename($file, ".php"));
        }
        return [$name, $class];
    }
}
