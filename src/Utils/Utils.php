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

    static function GetAppPath()
    {
        return self::GetRootPath() . "/app";
    }

    // the framework's own src folder
    static function GetFrameworkPath()
    {
        return self::CleanPath(dirname(__DIR__));
    }

    static function GetCustomPath()
    {
        return self::GetRootPath() . "/src/TirianExt";
    }

    static function GetSrcPath()
    {
        return self::GetRootPath() . "/src";
    }

    static function GetDatabasePath()
    {
        return self::GetRootPath() . "/database";
    }

    static function GetStoragePath()
    {
        return self::GetRootPath() . "/storage";
    }
}
