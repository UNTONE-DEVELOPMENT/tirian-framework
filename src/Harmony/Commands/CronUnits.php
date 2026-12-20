<?php

namespace Tirian\Harmony\Commands;

use Tirian\Config\Project;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

class CronUnits extends HarmonyCommand
{
    public static $name = "cron:units";
    public static $description = "print the systemd service and timer that run harmony cron every minute";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $name = Project::Name() . "-cron";
        $root = Utils::GetRootPath();
        $php = Shell::PhpBinary();
        $user = getenv("USER");
        if (function_exists("posix_geteuid")) {
            $user = posix_getpwuid(posix_geteuid())["name"];
        }

        echo "# /etc/systemd/system/$name.service\n";
        echo "[Unit]\n";
        echo "Description=" . Project::Name() . " tirian cron tick\n\n";
        echo "[Service]\n";
        echo "Type=oneshot\n";
        echo "User=$user\n";
        echo "WorkingDirectory=$root\n";
        echo "ExecStart=$php $root/harmony cron\n\n";

        echo "# /etc/systemd/system/$name.timer\n";
        echo "[Unit]\n";
        echo "Description=run " . Project::Name() . " tirian cron every minute\n\n";
        echo "[Timer]\n";
        echo "OnCalendar=*-*-* *:*:00\n";
        echo "Persistent=true\n\n";
        echo "[Install]\n";
        echo "WantedBy=timers.target\n\n";

        echo "# then: systemctl daemon-reload && systemctl enable --now $name.timer\n";
        return 0;
    }
}
