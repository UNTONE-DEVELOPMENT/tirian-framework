<?php

namespace Tirian\Harmony\Commands;

use RuntimeException;
use Tirian\Harmony\HarmonyCommand;

class Init extends HarmonyCommand
{
    public static $group = "Framework";
    public static $flags = ["--react", "--svelte", "--framework <path>", "--no-install"];
    public static $description = "scaffold a site in the current folder, existing files are kept";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $react = false;
        $svelte = false;
        $install = true;
        $framework = NewSite::$defaultFramework;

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
            } else {
                throw new RuntimeException("Unknown option $param");
            }
        }

        $target = getcwd();
        return NewSite::Build($target, basename($target), ["react" => $react, "svelte" => $svelte], $framework, $install);
    }
}
