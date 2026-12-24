<?php

namespace Tirian\Harmony\Commands;

use RuntimeException;
use Tirian\Deploy\Deployer;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Plugins\Deploy\Deploy as DeployPlugin;

class Deploy extends HarmonyCommand
{
    public static $group = "Release";
    public static $usage = "[tag]";
    public static $flags = ["--artifact <path>"];
    public static $description = "deploy the newest tag, or the one given";

    function Run($params)
    {
        $tag = "";
        $artifact = null;

        for ($i = 0; $i < count($params); $i++) {
            $param = $params[$i];
            if ($param == "--artifact") {
                $artifact = true;
                $next = $params[$i + 1] ?? "";
                if ($next != "" && !str_starts_with($next, "--")) {
                    $artifact = $next;
                    $i++;
                }
                continue;
            }
            if (str_starts_with($param, "--")) {
                throw new RuntimeException("Unknown option $param");
            }
            $tag = $param;
        }

        if ($artifact === true && !DeployPlugin::IsEnabled()) {
            throw new RuntimeException("--artifact without a path downloads from GitHub, enable the Deploy plugin in boot: \$app->Enable(Tirian\\Plugins\\Deploy::class)");
        }

        return Deployer::Start($tag, $artifact);
    }
}
