<?php

namespace Tirian\Harmony\Commands;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tirian\Config\AppConfigProvider;
use Tirian\Config\FrameworkConfig;
use Tirian\Config\FrameworkConfigProvider;
use Tirian\Config\Project;
use Tirian\Frontend\Assets;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Bun;
use Tirian\Internals\Shell;
use Tirian\Routing;
use Tirian\Utils\Utils;

class Test extends HarmonyCommand
{
    public static $group = "Development";
    public static $usage = "[flow or task]";
    public static $flags = ["--show"];
    public static $description = "use the site in a real browser";

    // the harmony dev this started, null when it was already running
    private $dev = null;
    // on top of .env, for everything this starts
    private $env = [];

    function Run($params)
    {
        $show = in_array("--show", $params, true);
        $params = array_values(array_diff($params, ["--show"]));

        if (!FrameworkConfig::IsDev()) {
            echo "test only works with DEV=true\n";
            return 1;
        }
        $folder = Utils::GetSitePath() . "/Tests";
        if (!is_dir($folder)) {
            echo "There's no site/Tests yet, make site/Tests/Flows/Full.js to start\n";
            return 1;
        }

        $name = $params[0] ?? "Full";
        $flows = $this->Files($folder . "/Flows");
        $tasks = $this->Files($folder . "/Tasks");
        $file = $flows[$name] ?? $tasks[$name] ?? null;
        if ($file === null) {
            echo "No flow or task called $name\n";
            echo "Flows: " . implode(", ", array_keys($flows)) . "\n";
            echo "Tasks: " . implode(", ", array_keys($tasks)) . "\n";
            return 1;
        }

        Bun::Check();
        if (!$this->Install($folder)) {
            return 1;
        }

        $storage = Utils::GetStoragePath() . "/tests";
        if (!is_dir($storage)) {
            mkdir($storage, 0775, true);
        }
        foreach (glob($storage . "/*.png") as $screenshot) {
            unlink($screenshot);
        }

        $url = rtrim(FrameworkConfig::Get("TEST_URL"), "/");
        // a live site has its own database, nothing here may touch the one in .env for it
        $local = $url == "" || $url == rtrim(FrameworkConfig::Get("URL"), "/");

        try {
            $running = $url != "" || $this->DevIsRunning();
            if (!$running) {
                $this->SetEnv();
            }
            if ($local) {
                $this->Scrub();
            }
            if ($url == "") {
                $url = $this->Start($running, $storage);
            }
            $options = [
                "name" => $name,
                "file" => $file,
                // only means something after everything ran
                "untested" => !isset($params[0]),
                "url" => $url,
                "local" => $local,
                "show" => $show,
            ];
            return $this->Tests($options, $storage);
        } finally {
            $this->Stop();
        }
    }

    // name => file
    private function Files($folder)
    {
        $files = [];
        if (!is_dir($folder)) {
            return $files;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() == "js") {
                $files[$file->getBasename(".js")] = Utils::CleanPath($file->getPathname());
            }
        }
        ksort($files);
        return $files;
    }

    // site/Tests is a bun workspace like a service, its package.json is always the same
    private function Install($folder)
    {
        $file = $folder . "/package.json";
        if (!file_exists($file)) {
            $data = [
                "name" => "tests",
                "private" => true,
                "type" => "module",
                "dependencies" => ["tirian-testing" => "workspace:*"],
            ];
            file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }
        if (Bun::IsCurrent()) {
            return true;
        }

        Bun::WriteRootPackage();
        $code = Bun::Install(false, function ($line) {
            echo $line . "\n";
        });
        return $code == 0;
    }

    private function DevIsRunning()
    {
        if (!file_exists(Assets::DevPath())) {
            return false;
        }
        $dev = json_decode(file_get_contents(Assets::DevPath()), true);
        $socket = @stream_socket_client("tcp://127.0.0.1:" . $dev["php"], $errno, $errstr, 0.2);
        // left over from one that crashed
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        $database = FrameworkConfig::Get("TEST_DB_NAME");
        if ($database != "" && $database != FrameworkConfig::Get("DB_NAME")) {
            throw new RuntimeException("harmony dev is running on " . FrameworkConfig::Get("DB_NAME") . " and TEST_DB_NAME is $database, stop it first");
        }
        return true;
    }

    // only for a site this starts itself
    private function SetEnv()
    {
        $names = FrameworkConfig::Get("TEST_EMPTY");
        $providers = [FrameworkConfigProvider::Instance()];
        if (AppConfigProvider::$current !== null) {
            $providers[] = AppConfigProvider::$current;
        }
        foreach ($providers as $provider) {
            foreach ($provider->Definitions() as $name => $key) {
                if ($name == "MAIL_HOST" || str_contains($name, "WEBHOOK")) {
                    $names[] = $name;
                }
            }
        }
        foreach ($names as $name) {
            $this->env[$name] = "";
        }

        $database = FrameworkConfig::Get("TEST_DB_NAME");
        if ($database != "") {
            $this->env["DB_NAME"] = $database;
            $this->Harmony(["db:migrate"]);
        }
    }

    // so the test users are like someone who's never been there
    private function Scrub()
    {
        foreach (FrameworkConfig::Get("TEST_USERS") as $user) {
            echo "Scrubbing user $user\n";
            $this->Harmony(["user:scrub", $user, "--yes"]);
        }
    }

    private function Harmony($params)
    {
        $command = $this->EnvCommand() . escapeshellarg(Shell::PhpBinary()) . " harmony " . implode(" ", array_map("escapeshellarg", $params));
        $output = [];
        $code = Shell::Run($command, Utils::GetRootPath(), function ($line) use (&$output) {
            $output[] = $line;
        });
        if ($code != 0) {
            throw new RuntimeException("harmony " . $params[0] . " failed:\n" . implode("\n", $output));
        }
    }

    // in the command itself, proc_open leaves out empty values
    private function EnvCommand()
    {
        $command = "exec env ";
        foreach ($this->env as $name => $value) {
            $command .= escapeshellarg($name . "=" . $value) . " ";
        }
        return $command;
    }

    // returns the site's url
    private function Start($running, $storage)
    {
        if ($running) {
            echo "Using the harmony dev that's already running, so its webhooks and mail are on\n";
            $dev = json_decode(file_get_contents(Assets::DevPath()), true);
            return Dev::PageUrl($dev["php"]);
        }

        // a file, a pipe nobody reads would fill up and stop it
        $log = $storage . "/dev.log";
        echo "Starting the site\n";
        $command = $this->EnvCommand() . escapeshellarg(Shell::PhpBinary()) . " harmony dev";
        $this->dev = proc_open($command, [1 => ["file", $log, "w"], 2 => ["redirect", 1]], $pipes, Utils::GetRootPath());

        while (true) {
            $status = proc_get_status($this->dev);
            $output = file_get_contents($log);
            if (str_contains($output, "Ready at ")) {
                return Dev::PageUrl((int)Project::Json("dev.port", 8900));
            }
            if (!$status["running"] || str_contains($output, "Build failed")) {
                throw new RuntimeException("The site didn't start:\n" . $output);
            }
            usleep(200000);
        }
    }

    private function Tests($options, $storage)
    {
        $routes = [];
        foreach (Routing::Collect() as $route) {
            // tirian's own pages aren't the site's to test
            if (str_starts_with($route["path"], "/tirian") || str_starts_with($route["path"], "/api/tirian")) {
                continue;
            }
            $routes[] = ["method" => $route["method"], "path" => $route["path"]];
        }
        file_put_contents($storage . "/routes.json", json_encode($routes));

        $options = array_merge($options, [
            "browser" => FrameworkConfig::Get("TEST_BROWSER"),
            "users" => FrameworkConfig::Get("TEST_USERS"),
            "root" => Utils::GetRootPath(),
            "storage" => $storage,
            "routes" => $storage . "/routes.json",
            "php" => Shell::PhpBinary(),
        ]);

        $runner = dirname(Utils::GetFrameworkPath()) . "/testing/src/Runner.js";
        $command = $this->EnvCommand() . "bun " . escapeshellarg($runner);
        echo "Testing " . $options["url"] . "\n";
        $env = array_merge(getenv(), ["TIRIAN_TEST" => json_encode($options)]);
        $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, Utils::GetRootPath(), $env);
        return proc_close($process);
    }

    private function Stop()
    {
        if ($this->dev === null) {
            return;
        }
        $status = proc_get_status($this->dev);
        if ($status["running"]) {
            Shell::KillTree($status["pid"]);
        }
        proc_close($this->dev);
        $this->dev = null;
        // it's gone already when dev got to clean up
        if (file_exists(Assets::DevPath())) {
            unlink(Assets::DevPath());
        }
    }
}
