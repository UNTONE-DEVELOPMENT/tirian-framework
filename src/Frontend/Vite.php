<?php

namespace Tirian\Frontend;

use RuntimeException;
use Tirian\Internals\Bun;
use Tirian\Utils\Utils;

// how harmony starts vite for a site
class Vite
{
    private static $entries = [];
    private static $sourceMaps = false;
    private static $pageRouter = false;
    private static $translations = false;
    private static $translationsWrapper = null;

    // builds put them in storage/sourcemaps, never in public
    static function KeepSourceMaps()
    {
        self::$sourceMaps = true;
    }

    // puts the page router in the build and scopes the css in Css/Views to its page
    static function UsePageRouter()
    {
        self::$pageRouter = true;
    }

    // compiles lingui's macros. $wrapper is for Translations::SetWrapper
    static function UseTranslations($wrapper = null)
    {
        self::$translations = true;
        if ($wrapper !== null) {
            self::$translationsWrapper = $wrapper;
        }
    }

    // plugins with their own pages call this in Register(), $file is inside the tirian npm package's src
    // print it with Assets::EntryTags
    static function AddEntry($name, $file)
    {
        self::$entries[$name] = $file;
    }

    // what tirian/vite reads when harmony starts it
    static function Env()
    {
        $env = ["TIRIAN_ENTRIES" => json_encode((object)self::$entries)];
        if (self::$sourceMaps) {
            $env["TIRIAN_SOURCE_MAPS"] = "1";
        }
        if (self::$pageRouter) {
            $env["TIRIAN_PAGE_ROUTER"] = "1";
        }
        if (self::$translations) {
            $env["TIRIAN_TRANSLATIONS"] = "1";
        }
        if (self::$translationsWrapper !== null) {
            $env["TIRIAN_TRANSLATIONS_WRAPPER"] = self::$translationsWrapper;
        }
        return $env;
    }

    static function Dir()
    {
        return Utils::GetRootPath() . "/frontend";
    }

    // sites without their own vite.config.js use the one shipped in the tirian npm package
    static function Command($sub = "")
    {
        $command = "bun --bun vite";
        if ($sub != "") {
            $command .= " " . $sub;
        }
        if (!file_exists(self::Dir() . "/vite.config.js")) {
            $command .= " --config node_modules/tirian/vite.config.js";
        }
        return $command;
    }

    static function Check()
    {
        if (!is_dir(self::Dir())) {
            throw new RuntimeException("No frontend folder at " . self::Dir());
        }
        Bun::Check();
        if (!is_dir(self::Dir() . "/node_modules")) {
            throw new RuntimeException("Frontend dependencies are missing, run harmony install");
        }
    }
}
