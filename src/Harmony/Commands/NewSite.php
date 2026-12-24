<?php

namespace Tirian\Harmony\Commands;

use RuntimeException;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\LocalFramework;
use Tirian\Internals\Scaffold;
use Tirian\Internals\Shell;

class NewSite extends HarmonyCommand
{
    public static $name = "new";
    public static $group = "Framework";
    public static $usage = "<folder>";
    public static $flags = ["--react", "--svelte", "--framework <path>", "--no-install"];
    public static $description = "create a site";
    public static $allowInvalidConfig = true;
    // set by the harmony script in the framework folder, used when --framework isn't given
    public static $defaultFramework = "";

    function Run($params)
    {
        $target = null;
        $react = false;
        $svelte = false;
        $install = true;
        $framework = self::$defaultFramework;

        for ($i = 0; $i < count($params); $i++) {
            $param = $params[$i];
            if ($param == "--react") {
                $react = true;
            } elseif ($param == "--svelte") {
                $svelte = true;
            } elseif ($param == "--no-install") {
                $install = false;
            } elseif ($param == "--framework") {
                $i++;
                if (!isset($params[$i])) {
                    throw new RuntimeException("--framework needs a path");
                }
                $framework = realpath($params[$i]);
                if ($framework === false) {
                    throw new RuntimeException("Framework path " . $params[$i] . " does not exist");
                }
            } elseif (str_starts_with($param, "--")) {
                throw new RuntimeException("Unknown option $param");
            } else {
                $target = $param;
            }
        }

        if ($target === null) {
            throw new RuntimeException("Give the new site a folder: harmony new <folder>");
        }
        if (!str_starts_with($target, "/")) {
            $target = getcwd() . "/" . $target;
        }
        if (is_dir($target) && count(scandir($target)) > 2) {
            $harmony = "harmony";
            if ($framework != "") {
                $harmony = $framework . "/harmony";
            }
            throw new RuntimeException("$target already exists and is not empty, run $harmony init inside it");
        }
        if (!is_dir($target)) {
            mkdir($target, 0775, true);
        }
        $target = rtrim(realpath($target), "/");

        return self::Build($target, basename($target), ["react" => $react, "svelte" => $svelte], $framework, $install);
    }

    // shared with init
    static function Build($target, $name, $options, $framework, $install)
    {
        $written = Scaffold::Create($target, $name, $options);
        echo "Created " . count($written) . " files in $target\n";

        if (!$install) {
            echo "Skipped installs, run composer install and ./harmony install yourself\n";
            if ($framework != "") {
                echo "Then ./harmony framework:link $framework\n";
            }
            return 0;
        }

        echo "composer install\n";
        $code = Shell::Run("composer install --no-interaction", $target, function ($line) {
            echo "  " . $line . "\n";
        });
        if ($code != 0) {
            throw new RuntimeException("composer install failed (exit code $code)");
        }

        if ($framework != "") {
            LocalFramework::Link($target, $framework);
            echo "Linked vendor/tirian/framework -> $framework\n";
        }

        echo "harmony install\n";
        $code = Shell::Run(escapeshellarg(Shell::PhpBinary()) . " harmony install", $target, function ($line) {
            echo "  " . $line . "\n";
        });
        if ($code != 0) {
            throw new RuntimeException("harmony install failed (exit code $code)");
        }

        echo "\nDone. cd " . $target . " && ./harmony dev\n";
        return 0;
    }
}
