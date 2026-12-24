<?php

namespace Tirian\Harmony\Commands;

use Tirian\Config\Project;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Internals\TaskRunner;
use Tirian\Utils\Utils;

class CronUnits extends HarmonyCommand
{
    public static $name = "cron:units";
    public static $group = "Tasks and services";
    public static $description = "print the systemd units that run harmony cron every minute, and cron:fast if the site needs it";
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

        $units = "$name.timer";
        if (count(TaskRunner::FastTasks()) > 0) {
            $this->FastUnit("$name-fast", $root, $php, $user);
            $units .= " $name-fast.service";
        }

        echo "# then: systemctl daemon-reload && systemctl enable --now $units\n";
        return 0;
    }

    private function FastUnit($name, $root, $php, $user)
    {
        echo "# /etc/systemd/system/$name.service\n";
        echo "[Unit]\n";
        echo "Description=" . Project::Name() . " tirian tasks that run more than once a minute\n";
        echo "After=network.target mysql.service\n";
        // otherwise systemd can give up on it while the database is down
        echo "StartLimitIntervalSec=0\n\n";
        echo "[Service]\n";
        echo "User=$user\n";
        echo "WorkingDirectory=$root\n";
        echo "ExecStart=$php $root/harmony cron:fast\n";
        // it exits on purpose after a deploy, this brings it back on the new code
        echo "Restart=always\n";
        echo "RestartSec=2\n\n";
        echo "[Install]\n";
        echo "WantedBy=multi-user.target\n\n";
    }
}
