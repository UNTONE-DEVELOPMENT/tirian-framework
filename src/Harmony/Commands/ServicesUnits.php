<?php

namespace Tirian\Harmony\Commands;

use Tirian\Config\Project;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

class ServicesUnits extends HarmonyCommand
{
    public static $name = "services:units";
    public static $group = "Tasks and services";
    public static $description = "print the systemd service that runs cron and every bun service";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $root = Utils::GetRootPath();
        $php = Shell::PhpBinary();
        $user = getenv("USER");
        if (function_exists("posix_geteuid")) {
            $user = posix_getpwuid(posix_geteuid())["name"];
        }

        $name = Project::Name() . "-services";
        echo "# /etc/systemd/system/$name.service\n";
        echo "[Unit]\n";
        echo "Description=" . Project::Name() . " services\n";
        echo "After=network.target mysql.service\n\n";
        echo "[Service]\n";
        echo "User=$user\n";
        echo "WorkingDirectory=$root\n";
        echo "ExecStart=$php $root/harmony service all\n";
        // it exits on purpose after a deploy, this brings it back on the new code
        echo "Restart=always\n";
        echo "RestartSec=2\n";
        // service all stops the rest itself, so a running task can finish
        echo "KillMode=mixed\n\n";
        echo "[Install]\n";
        echo "WantedBy=multi-user.target\n\n";

        echo "# then: systemctl daemon-reload && systemctl enable --now $name.service\n";
        return 0;
    }
}
