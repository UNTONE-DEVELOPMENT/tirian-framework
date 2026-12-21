<?php

namespace Tirian\Utils;

use Tirian\Config\Project;

class Utils
{
    static function CleanPath($path)
    {
        return str_replace("\\", "/", $path);
    }

    static function GetRootPath()
    {
        return Project::Root();
    }

    // the framework's own src folder
    static function GetFrameworkPath()
    {
        return self::CleanPath(dirname(__DIR__));
    }

    // everything tirian reads from a site
    static function GetSitePath()
    {
        return self::GetRootPath() . "/site";
    }

    static function GetRoutesPath()
    {
        return self::GetSitePath() . "/Routes";
    }

    static function GetContentPath()
    {
        return self::GetSitePath() . "/Content";
    }

    static function GetDatabasePath()
    {
        return self::GetSitePath() . "/Database";
    }

    static function GetStoragePath()
    {
        return self::GetRootPath() . "/storage";
    }

    // GettingStarted is getting_started, UIKit is ui_kit
    static function SnakeCase($text)
    {
        $text = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $text);
        $text = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', $text);
        return strtolower($text);
    }
}
