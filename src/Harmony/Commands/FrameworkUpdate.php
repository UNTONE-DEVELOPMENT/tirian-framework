<?php

namespace Tirian\Harmony\Commands;

use RuntimeException;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\LocalFramework;
use Tirian\Internals\Scaffold;
use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

class FrameworkUpdate extends HarmonyCommand
{
    public static $name = "framework:update";
    public static $description = "update to the newest framework tag, a link stays in place";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $root = Utils::GetRootPath();
        // also loads Shell before the framework files can disappear
        if (!Shell::Exists("composer")) {
            throw new RuntimeException("composer isn't installed");
        }
        class_exists(Scaffold::class);

        $newest = LocalFramework::NewestTag();
        if ($newest === null) {
            throw new RuntimeException("No tags on " . LocalFramework::$repository);
        }
        echo "Newest framework tag is $newest\n";

        // composer would replace the link, so it comes out first and goes back after
        $path = LocalFramework::InstallPath($root);
        $target = LocalFramework::Target($root);
        $link = null;
        if ($target !== null) {
            $link = readlink($path);
            LocalFramework::Unlink($root);
        }

        $constraint = "tirian/framework:~" . ltrim($newest, "v");
        echo "composer require $constraint\n";
        $code = Shell::Run("composer require " . escapeshellarg($constraint) . " --no-interaction", $root, function ($line) {
            echo "  " . $line . "\n";
        });

        if ($target !== null) {
            if (is_dir($path)) {
                LocalFramework::Link($root, $target);
            } else {
                // composer failed before installing anything
                symlink($link, $path);
            }
            echo "Linked vendor/tirian/framework -> $target\n";
        }

        if ($code != 0) {
            throw new RuntimeException("composer require failed (exit code $code)");
        }
        echo "Updated to $newest, commit composer.json and composer.lock\n";
        return 0;
    }
}
