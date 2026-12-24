<?php

namespace Tirian\Harmony\Commands;

use Tirian\Config\FrameworkConfig;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

class Tag extends HarmonyCommand
{
    public static $group = "Release";
    public static $usage = "<version>";
    public static $flags = ["--no-test"];
    public static $description = "tag a release, tests it first with TEST_BEFORE_TAG=true";

    function Run($params)
    {
        $skip = in_array("--no-test", $params, true);
        $params = array_values(array_diff($params, ["--no-test"]));
        if (count($params) != 1) {
            echo "Usage: tag <version> [--no-test]\n";
            return 1;
        }
        $version = $params[0];

        if (FrameworkConfig::Get("TEST_BEFORE_TAG") && !$skip) {
            $test = new Test();
            if ($test->Run([]) != 0) {
                echo "\nNot tagged, --no-test tags it anyway\n";
                return 1;
            }
        }

        $result = Shell::Capture("git tag -- " . escapeshellarg($version), Utils::GetRootPath());
        if ($result[0] != 0) {
            echo $result[1] . "\n";
            return 1;
        }
        echo "Tagged $version, push it with git push origin $version\n";
        return 0;
    }
}
