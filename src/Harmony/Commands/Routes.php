<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Routing;
use Tirian\Utils\Utils;

class Routes extends HarmonyCommand
{
    public static $group = "Development";
    public static $description = "list all routes and their route block keys";

    function Run($params)
    {
        $this->Show(Routing::Collect());

        foreach (Routing::$hosts as $host) {
            echo "\n" . implode(", ", $host["patterns"]) . "\n";
            $this->Show(Routing::CollectHost($host));
        }
    }

    private function Show($routes)
    {
        $root = Utils::GetRootPath() . "/";

        foreach ($routes as $route) {
            $keys = $route["block"]()->Keys();
            $target = str_replace($root, "", $route["target"]);

            echo str_pad($route["method"], 6);
            echo str_pad($route["path"], 36);
            echo str_pad($route["type"], 10);
            echo str_pad($target, 44);
            if (count($keys) > 0) {
                echo "[" . implode(", ", $keys) . "]";
            }
            echo "\n";
        }
    }
}
