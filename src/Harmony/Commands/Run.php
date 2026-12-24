<?php

namespace Tirian\Harmony\Commands;

use Tirian\Harmony\HarmonyCommand;
use Tirian\Utils\Utils;

class Run extends HarmonyCommand
{
    public static $group = "Development";
    public static $usage = "[ip:port]";
    public static $description = "start the php dev server";

    function Run($params)
    {
        $ip_port = $params[0] ?? "";
        $parts = explode(":", $ip_port);
        $ip = $parts[0];
        if ($ip == "") $ip = "127.0.0.1";
        $port = $parts[1] ?? "";
        if ($port == "") $port = 8900;
        echo "Starting server on http://$ip:$port";
        echo "\n";
        echo Utils::GetRootPath() . "/public\n";
        $router = dirname(Utils::GetFrameworkPath()) . "/bin/router.php";
        passthru("php -S $ip:$port -t " . escapeshellarg(Utils::GetRootPath() . "/public") . " " . escapeshellarg($router));
    }
}
