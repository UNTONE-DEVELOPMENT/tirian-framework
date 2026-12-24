<?php

namespace Tirian\Harmony\Commands;

use RuntimeException;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Bun;
use Tirian\Internals\LocalFramework;
use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

class FrameworkUnlink extends HarmonyCommand
{
    public static $name = "framework:unlink";
    public static $group = "Framework";
    public static $description = "go back to the framework version in composer.lock";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $root = Utils::GetRootPath();
        if (!LocalFramework::IsLinked($root)) {
            echo "Not linked, nothing to do\n";
            return 0;
        }
        // also loads Shell before the framework files disappear
        if (!Shell::Exists("composer")) {
            throw new RuntimeException("composer isn't installed");
        }

        class_exists(Bun::class);

        // kept so a failed install can put the link back
        $link = readlink(LocalFramework::InstallPath($root));
        LocalFramework::Unlink($root);

        echo "composer install\n";
        $code = Shell::Run("composer install --no-interaction", $root, function ($line) {
            echo "  " . $line . "\n";
        });
        if ($code != 0) {
            symlink($link, LocalFramework::InstallPath($root));
            throw new RuntimeException("composer install failed (exit code $code), still linked to the local framework. If composer.lock is out of date, run composer update tirian/framework");
        }
        Bun::InstallAfterSwitch();
        echo "Back on the installed framework\n";
        return 0;
    }
}
