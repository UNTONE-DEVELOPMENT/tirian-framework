<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class Tasks extends FileRegistry
{
    protected static $recursive = true;

    protected static function FrameworkRoot()
    {
        return [Utils::GetFrameworkPath() . "/Tasks", "Tirian\\Tasks"];
    }

    protected static function ExtRoot()
    {
        return [Utils::GetCustomPath() . "/Tasks", "TirianExt\\Tasks"];
    }

    protected static function DefaultRoots()
    {
        return [[Utils::GetSrcPath() . "/Tasks", "App\\Tasks"]];
    }

    // Single/PortfolioKeys.php is Single.PortfolioKeys, class App\Tasks\Single\PortfolioKeys
    protected static function Entry($file, $root)
    {
        $relative = substr($file, strlen(rtrim($root[0], "/") . "/"), -4);
        $class = $root[1] . "\\" . str_replace("/", "\\", $relative);
        if (!class_exists($class)) {
            require_once $file;
        }
        return [str_replace("/", ".", $relative), $class];
    }
}
