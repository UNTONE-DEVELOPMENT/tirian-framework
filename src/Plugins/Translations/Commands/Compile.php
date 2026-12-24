<?php

namespace Tirian\Plugins\Translations\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Plugins\Translations\Catalogs;
use Tirian\Plugins\Translations\Translations;

class Compile extends HarmonyCommand
{
    public static $name = "translations:compile";
    public static $group = "Translations";
    public static $description = "turn the po files into what the site reads";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $counts = Catalogs::Compile();
        if (count($counts) == 0) {
            echo "No po files for the site's languages in " . Translations::Folder() . "\n";
            return 0;
        }
        foreach ($counts as $catalog => $count) {
            echo $catalog . ": " . $count . " messages\n";
        }
        return 0;
    }
}
