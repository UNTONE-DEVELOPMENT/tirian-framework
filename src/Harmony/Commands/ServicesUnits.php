<?php

namespace Tirian\Harmony\Commands;

use Tirian\Config\Project;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Registries\Services;
use Tirian\Utils\Utils;

class ServicesUnits extends HarmonyCommand
{
    public static $name = "services:units";
    public static $group = "Tasks and services";
    public static $description = "print a systemd service for every bun service";

    function Run($params)
    {
        $root = Utils::GetRootPath();
        $php = Shell::PhpBinary();
        $user = getenv("USER");
        if (function_exists("posix_geteuid")) {
            $user = posix_getpwuid(posix_geteuid())["name"];
        }

        $services = Services::GetAll();
        if (count($services) == 0) {
            echo "This site has no services\n";
            return 0;
        }

        $names = [];
        foreach ($services as $service => $folder) {
            $name = Project::Name() . "-" . strtolower($service);
            $names[] = $name . ".service";

            echo "# /etc/systemd/system/$name.service\n";
            echo "[Unit]\n";
            echo "Description=" . Project::Name() . " $service service\n";
            echo "After=network.target mysql.service\n\n";
            echo "[Service]\n";
            echo "User=$user\n";
            echo "WorkingDirectory=$root\n";
            echo "ExecStart=$php $root/harmony service $service\n";
            // deploys make services exit on purpose, this brings them back on the new code
            echo "Restart=always\n";
            echo "RestartSec=2\n\n";
            echo "[Install]\n";
            echo "WantedBy=multi-user.target\n\n";
        }

        echo "# then: systemctl daemon-reload && systemctl enable --now " . implode(" ", $names) . "\n";
        return 0;
    }
}
