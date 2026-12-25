<?php

namespace Tirian\Internals;

use RuntimeException;
use Tirian\Config\AppConfigProvider;
use Tirian\Config\FrameworkConfigProvider;
use Tirian\Config\Project;
use Tirian\Plugin;
use Tirian\Registries\Services;
use Tirian\Utils\Utils;

// one bun workspace per site: the frontend, every service and the framework's js packages
// the root package.json is written by harmony install, each workspace has its own
class Bun
{
    static function Check()
    {
        if (!Shell::Exists("bun")) {
            throw new RuntimeException("bun isn't installed, see https://bun.com/docs/installation");
        }
    }

    // where a workspace folder is, relative to the site root
    // the framework is always vendor/tirian/framework, even when it's linked to a checkout somewhere else,
    // so package.json and bun.lock come out the same on every machine
    static function Relative($path)
    {
        $root = Utils::GetRootPath();
        $vendor = $root . "/vendor/tirian/framework";
        $framework = dirname(Utils::GetFrameworkPath());

        $path = Utils::CleanPath($path);
        $real = realpath($path);
        if ($real !== false) {
            $real = Utils::CleanPath($real);
            $frameworkReal = Utils::CleanPath((string)realpath($framework));
            if ($frameworkReal != "" && str_starts_with($real, $frameworkReal . "/")) {
                return "vendor/tirian/framework/" . substr($real, strlen($frameworkReal) + 1);
            }
            $path = $real;
        }

        if (str_starts_with($path, $vendor . "/")) {
            return substr($path, strlen($root) + 1);
        }
        if (str_starts_with($path, $root . "/")) {
            return substr($path, strlen($root) + 1);
        }
        throw new RuntimeException("$path is outside the site, it can't be a workspace");
    }

    static function Workspaces()
    {
        $workspaces = [];
        if (is_dir(Utils::GetRootPath() . "/frontend")) {
            $workspaces[] = "frontend";
            $workspaces[] = "vendor/tirian/framework/frontend";
        }

        $services = Services::GetAll();
        if (count($services) > 0) {
            $workspaces[] = "vendor/tirian/framework/services";
        }
        foreach ($services as $name => $folder) {
            if (!file_exists($folder . "/package.json")) {
                throw new RuntimeException("Service $name has no package.json, it needs one even with no dependencies");
            }
            $workspaces[] = self::Relative($folder);
        }

        // harmony test makes this package.json
        $tests = Utils::GetSitePath() . "/Tests";
        if (file_exists($tests . "/package.json")) {
            $workspaces[] = "vendor/tirian/framework/testing";
            $workspaces[] = self::Relative($tests);
        }
        return $workspaces;
    }

    // true when it changed
    static function WriteRootPackage()
    {
        $file = Utils::GetRootPath() . "/package.json";
        $data = [
            "name" => Project::Name(),
            "private" => true,
            "workspaces" => self::Workspaces(),
        ];
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

        if (file_exists($file) && file_get_contents($file) === $json) {
            return false;
        }
        file_put_contents($file, $json);
        return true;
    }

    // the root package.json has to list exactly what's there now
    static function IsCurrent()
    {
        $file = Utils::GetRootPath() . "/package.json";
        if (!file_exists($file)) {
            return false;
        }
        $data = json_decode(file_get_contents($file), true);
        if (!is_array($data)) {
            return false;
        }
        return ($data["workspaces"] ?? null) === self::Workspaces();
    }

    static function Install($frozen = false, $onLine = null)
    {
        self::Check();
        $command = "bun install";
        if ($frozen) {
            $command .= " --frozen-lockfile";
        }
        return Shell::Run($command, Utils::GetRootPath(), $onLine);
    }

    // a checkout has its own node_modules, so linking or unlinking leaves packages missing
    // bun.lock stays as it is, it belongs to the release
    static function InstallAfterSwitch()
    {
        // never installed, harmony install does all of it later
        if (!file_exists(Utils::GetRootPath() . "/package.json")) {
            return;
        }

        self::Check();
        echo "bun install --no-save\n";
        $code = Shell::Run("bun install --no-save", Utils::GetRootPath(), function ($line) {
            echo "  " . $line . "\n";
        });
        if ($code != 0) {
            throw new RuntimeException("bun install failed (exit code $code), fix the problem and run harmony install");
        }
    }

    // every resolved config value, for services, which never read .env themselves
    static function Config()
    {
        $config = [];
        $providers = [FrameworkConfigProvider::Instance()];
        if (class_exists("Site\\AppConfig")) {
            $providers[] = \Site\AppConfig::Instance();
        }

        foreach ($providers as $provider) {
            foreach ($provider->Definitions() as $name => $key) {
                $result = $provider->Resolve($key);
                if ($result["from"] == "missing") {
                    continue;
                }
                $config[$name] = $result["value"];
            }
        }
        return $config;
    }

    // the command that runs one service, with what it needs in its environment
    static function ServiceCommand($name, $watch = false)
    {
        if (!Services::Has($name)) {
            throw new RuntimeException("Service '$name' not found, expected site/Services/$name/index.js");
        }
        $folder = Services::Get($name);

        $runner = dirname(Utils::GetFrameworkPath()) . "/services/src/Runner.js";
        $command = "exec bun ";
        if ($watch) {
            $command .= "--watch ";
        }
        $command .= escapeshellarg($runner) . " " . escapeshellarg($folder);

        $env = [
            "TIRIAN_SERVICE" => $name,
            "TIRIAN_ROOT" => Utils::GetRootPath(),
            "TIRIAN_CONFIG" => json_encode(self::Config()),
            "TIRIAN_SITE" => Project::Name(),
            "TIRIAN_SERVICES" => json_encode(array_keys(Services::GetAll())),
            "TIRIAN_PLUGINS" => json_encode(self::PluginNames()),
            "TIRIAN_FAST_TASKS" => json_encode(array_keys(TaskRunner::FastTasks())),
        ];
        return [$command, $env];
    }

    private static function PluginNames()
    {
        $names = [];
        foreach (Plugin::$enabled as $class => $plugin) {
            $names[] = $class::Name();
        }
        return $names;
    }

    // when a deploy last told everything to restart, 0 for never
    static function LastRestart()
    {
        $file = Utils::GetStoragePath() . "/services.restart";
        clearstatcache(true, $file);
        if (!file_exists($file)) {
            return 0;
        }
        return filemtime($file);
    }

    // services pick this up within a few seconds and exit, harmony service all starts them again
    // so does cron:fast, when it's for all of them
    // no name restarts all of them
    static function RestartServices($name = null)
    {
        $folder = Utils::GetStoragePath();
        $file = $folder . "/services.restart";
        if ($name !== null) {
            $folder .= "/services";
            $file = $folder . "/" . $name . ".restart";
        }
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        file_put_contents($file, (string)time());
    }
}
