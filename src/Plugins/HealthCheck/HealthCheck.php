<?php

namespace Tirian\Plugins\HealthCheck;

use Tirian\Config\FrameworkConfig;
use Tirian\Config\Project;
use Tirian\Internals\ServiceStatus;
use Tirian\Plugin;
use Tirian\Registries\Services;
use Tirian\Utils\Discord;
use Tirian\Utils\Utils;

// says so in discord when a service, cron, the database or the homepage goes down
// the HealthCheck service watches all of them, cron watches the HealthCheck service
class HealthCheck extends Plugin
{
    public static $prefix = "HEALTH";

    // a deploy or a restart is over well before this
    const GRACE_SECONDS = 90;

    function Register()
    {
        // can be empty in dev, in production a missing one would mean silence
        $this->Key("HEALTH_WEBHOOK", "string", required: true);
        $this->AddRoot(Services::class, __DIR__ . "/Services");
    }

    function OnCron()
    {
        if (FrameworkConfig::Skip("health alerts", ["HEALTH_WEBHOOK"])) {
            return;
        }
        $webhook = FrameworkConfig::Get("HEALTH_WEBHOOK");

        // {"since": when it was first found down, "told": whether discord knows}
        $file = Utils::GetStoragePath() . "/health_service.json";
        $down = null;
        if (file_exists($file)) {
            $down = json_decode(file_get_contents($file), true);
        }

        $status = ServiceStatus::Get("HealthCheck");
        if ($status["alive"]) {
            if ($down === null) {
                return;
            }
            if ($down["told"] && !Discord::Send($webhook, Project::Name() . ": HealthCheck is back", "Everything is being watched again.", 0x46a758)) {
                return;
            }
            unlink($file);
            return;
        }

        if ($down === null) {
            $down = ["since" => time(), "told" => false];
        }
        if (!$down["told"] && time() - $down["since"] >= self::GRACE_SECONDS) {
            $down["told"] = Discord::Send($webhook, Project::Name() . ": HealthCheck isn't running", "Nothing is watching the other services until it's back.", 0xe5484d);
        }
        file_put_contents($file, json_encode($down));
    }
}
