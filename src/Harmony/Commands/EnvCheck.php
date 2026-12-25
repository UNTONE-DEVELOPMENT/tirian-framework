<?php

namespace Tirian\Harmony\Commands;

use Tirian\Config\AppConfigProvider;
use Tirian\Config\Environment;
use Tirian\Config\FrameworkConfig;
use Tirian\Config\FrameworkConfigProvider;
use Tirian\Config\Project;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\TaskRunner;
use Tirian\Plugin;

class EnvCheck extends HarmonyCommand
{
    public static $name = "env:check";
    public static $group = "Config";
    public static $description = "show every config key, where it comes from and what is wrong";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $providers = ["framework" => FrameworkConfigProvider::Instance()];
        if (AppConfigProvider::$current !== null) {
            $providers["app"] = AppConfigProvider::$current;
        }

        $known = [];
        $missing = [];
        $devMissing = [];

        foreach ($providers as $label => $provider) {
            foreach ($provider->Definitions() as $name => $key) {
                $known[] = $name;
                foreach ($key["aliases"] as $alias) {
                    $known[] = $alias;
                }

                $from = "";
                $note = "";
                try {
                    $result = $provider->Resolve($key);
                    $from = $result["from"];
                    if ($from == "alias") {
                        $note = "(as " . $result["name"] . ", rename it to " . $name . ")";
                    }
                } catch (\RuntimeException $e) {
                    $from = "invalid";
                    $note = $e->getMessage();
                }

                if ($from == "missing") {
                    if ($key["source"] == "env" && FrameworkConfig::IsDev()) {
                        $devMissing[] = $name;
                    } else {
                        $missing[] = $name;
                    }
                }

                $where = $label;
                if ($key["plugin"] !== null) {
                    $where = "plugin " . $key["plugin"];
                }
                echo str_pad($name, 26) . str_pad($key["type"], 8) . str_pad($from, 11) . str_pad($where, 16) . $note . "\n";
            }
        }

        $problems = false;

        if (count($missing) > 0) {
            $problems = true;
            echo "\nMissing required keys: " . implode(", ", $missing) . "\n";
        }

        if (count($devMissing) > 0) {
            echo "\nNot set, fine in dev but required in prod: " . implode(", ", $devMissing) . "\n";
        }

        $unknown = [];
        foreach (array_keys(Environment::FileValues()) as $name) {
            if (!in_array($name, $known)) {
                $unknown[] = $name;
            }
        }
        if (count($unknown) > 0) {
            echo "\nIn .env but not defined by the framework, a plugin or AppConfig: " . implode(", ", $unknown) . "\n";
        }

        $enabled = [];
        foreach (Plugin::$enabled as $class => $plugin) {
            $enabled[] = $class::Name();
        }
        $configured = Project::Json("plugins", []);
        foreach (array_keys($configured) as $name) {
            if (!in_array($name, $enabled)) {
                echo "\nWarning: plugin '$name' is configured in tirian.json but never enabled\n";
            }
        }

        $fast = TaskRunner::FastStatus();
        if ($fast !== null && $fast["late"]) {
            $names = implode(", ", $fast["tasks"]);
            echo "\nWarning: cron:fast isn't running, so these tasks never run: $names. harmony services:units prints the service to set up\n";
        }

        if (!$problems) {
            echo "\nenv ok\n";
        }
        if ($problems) {
            return 1;
        }
        return 0;
    }
}
