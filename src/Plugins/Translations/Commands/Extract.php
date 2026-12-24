<?php

namespace Tirian\Plugins\Translations\Commands;

use Tirian\Frontend\Vite;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Plugins\Translations\Translations;
use Tirian\Utils\Utils;

class Extract extends HarmonyCommand
{
    public static $name = "translations:extract";
    public static $group = "Translations";
    public static $description = "write messages.pot from every string in php and js";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        Vite::Check();

        $script = dirname(Utils::GetFrameworkPath()) . "/frontend/src/translations/extract.js";
        $command = "bun " . escapeshellarg($script) . " " . escapeshellarg(Utils::GetRootPath()) . " " . escapeshellarg(Translations::Folder());
        return Shell::Run($command, Vite::Dir(), function ($line) {
            echo $line . "\n";
        });
    }
}
