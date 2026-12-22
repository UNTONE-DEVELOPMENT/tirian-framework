<?php

namespace Tirian\Harmony\Commands;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Config\Project;
use Tirian\Frontend\Assets;
use Tirian\Frontend\Vite;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Bun;
use Tirian\Internals\LocalFramework;
use Tirian\Internals\Shell;
use Tirian\Registries\Services;
use Tirian\Utils\Utils;

class Dev extends HarmonyCommand
{
    public static $description = "php dev server, a vite watch build and every service: dev [port]";
    public static $allowInvalidConfig = true;

    private $children = [];
    private $stop = false;
    private $phpStarted = false;
    // vite only reads its entries at startup, so a new view script needs a restart
    private $entries = "";
    private $entriesCheckedAt = 0;

    function Run($params)
    {
        Vite::Check();

        // php gets a fixed port (argument, then tirian.json dev.port, then 8900), only the reload socket's is random
        $phpPort = (int)Project::Json("dev.port", 8900);
        if (isset($params[0]) && $params[0] != "") {
            $phpPort = (int)$params[0];
        }
        if ($this->IsOpen($phpPort)) {
            throw new RuntimeException("Port $phpPort is already in use, stop whatever is on it or run harmony dev <port>");
        }
        $reloadPort = $this->FreePort([$phpPort]);

        $storage = Utils::GetStoragePath();
        if (!is_dir($storage)) {
            mkdir($storage, 0775, true);
        }
        file_put_contents(Assets::DevPath(), json_encode(["php" => $phpPort, "reload" => $reloadPort]));

        // an old manifest would make the site look ready before the first watch build finishes
        $manifest = Utils::GetRootPath() . "/public/dist/.vite/manifest.json";
        if (file_exists($manifest)) {
            unlink($manifest);
        }

        // without pcntl a ctrl+c ends this process without cleanup
        if (function_exists("pcntl_signal")) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, function () {
                $this->stop = true;
            });
            pcntl_signal(SIGTERM, function () {
                $this->stop = true;
            });
        } else {
            register_shutdown_function(function () {
                $this->Shutdown();
            });
        }

        $code = 0;
        try {
            $router = dirname(Utils::GetFrameworkPath()) . "/bin/router.php";
            $php = "exec " . Shell::PhpBinary() . " -S 127.0.0.1:" . $phpPort . " -t " . escapeshellarg(Utils::GetRootPath() . "/public") . " " . escapeshellarg($router);
            $this->Start("php", "36", $php, Utils::GetRootPath());
            $this->entries = $this->ViewEntries();
            $this->StartVite($reloadPort);
            $this->StartServices();
            echo "Waiting for the first build\n";

            $code = $this->Loop($phpPort, $reloadPort);
        } catch (RuntimeException $e) {
            fwrite(STDERR, $e->getMessage() . "\n");
            $code = 1;
        }

        $this->Shutdown();
        return $code;
    }

    private function FreePort($taken)
    {
        for ($i = 0; $i < 20; $i++) {
            $server = stream_socket_server("tcp://127.0.0.1:0", $errno, $errstr);
            if ($server === false) {
                throw new RuntimeException("Could not find a free port: $errstr");
            }
            $name = stream_socket_get_name($server, false);
            fclose($server);

            $port = (int)substr($name, strrpos($name, ":") + 1);
            if (!in_array($port, $taken)) {
                return $port;
            }
        }
        throw new RuntimeException("Could not find a free port");
    }

    private function Start($label, $color, $command, $cwd, $env = [])
    {
        $pipes = [];
        $fullEnv = null;
        if (count($env) > 0) {
            $fullEnv = array_merge(getenv(), $env);
        }
        $process = proc_open($command, [1 => ["pipe", "w"], 2 => ["redirect", 1]], $pipes, $cwd, $fullEnv);
        if (!is_resource($process)) {
            throw new RuntimeException("Could not start $label");
        }
        stream_set_blocking($pipes[1], false);

        $this->children[$label] = [
            "process" => $process,
            "pipe" => $pipes[1],
            "color" => $color,
            "buffer" => "",
            "held" => [],
        ];
    }

    // returns the exit code, output is held back until both servers answer or the first build fails
    private function Loop($phpPort, $reloadPort)
    {
        $up = false;
        $printing = false;
        $readyAt = 0;
        $started = time();

        while (!$this->stop) {
            $read = [];
            foreach ($this->children as $child) {
                $read[] = $child["pipe"];
            }
            $write = null;
            $except = null;
            if (@stream_select($read, $write, $except, 0, 200000) > 0) {
                foreach ($this->children as $label => $child) {
                    if (in_array($child["pipe"], $read)) {
                        $this->Pump($label, $printing);
                    }
                }
            }

            if ($printing && microtime(true) - $this->entriesCheckedAt > 1) {
                $this->entriesCheckedAt = microtime(true);
                $entries = $this->ViewEntries();
                if ($entries !== $this->entries) {
                    $this->entries = $entries;
                    $this->PrintLine("vite", "view scripts changed, restarting");
                    $this->RestartVite($reloadPort);
                }
            }

            foreach ($this->children as $label => $child) {
                $status = proc_get_status($child["process"]);
                if (!$status["running"]) {
                    $this->Pump($label, $printing);
                    if (!$printing) {
                        $this->Flush();
                    }
                    fwrite(STDERR, "$label stopped (exit code " . $status["exitcode"] . ")\n");
                    return 1;
                }
            }

            // up once php answers and the first build has written the manifest
            if (!$up && $this->PhpStarted() && $this->IsOpen($reloadPort) && file_exists(Utils::GetRootPath() . "/public/dist/.vite/manifest.json")) {
                $up = true;
                $readyAt = microtime(true);
                echo $this->PageUrl($phpPort) . "\n";
                $linked = LocalFramework::Target(Utils::GetRootPath());
                if ($linked !== null) {
                    echo "Framework linked to $linked\n";
                }
                $missing = FrameworkConfig::Missing();
                if (count($missing) > 0) {
                    echo "Not set in .env: " . implode(", ", $missing) . "\n";
                }
            }
            // vite keeps watching after a failed build, so this does too
            if (!$up && !$printing && $this->PhpStarted() && $this->BuildFailed()) {
                $printing = true;
                $this->Flush();
                echo "The first build failed, waiting for changes\n";
            }
            // the first build's output is dropped, later rebuilds are printed
            if ($up && !$printing && microtime(true) - $readyAt > 0.5) {
                $printing = true;
                $this->children["php"]["held"] = [];
                $this->children["vite"]["held"] = [];
                // services say useful things while starting, so those are kept
                foreach ($this->children as $label => $child) {
                    foreach ($child["held"] as $line) {
                        $this->PrintLine($label, $line);
                    }
                    $this->children[$label]["held"] = [];
                }
            }
            if (!$up && !$printing && time() - $started > 60) {
                $this->Flush();
                fwrite(STDERR, "Servers did not come up in 60 seconds\n");
                return 1;
            }
        }
        return 0;
    }

    private function StartVite($reloadPort)
    {
        $this->Start("vite", "35", "exec " . Vite::Command("build --watch"), Vite::Dir(), array_merge(Vite::Env(), ["TIRIAN_RELOAD_PORT" => $reloadPort]));
    }

    // bun --watch restarts a service when its files change
    private function StartServices()
    {
        if (count(Services::GetAll()) == 0) {
            return;
        }
        if (!Bun::IsCurrent()) {
            throw new RuntimeException("The services changed since the last install, run harmony install");
        }
        foreach (Services::GetAll() as $name => $folder) {
            $command = Bun::ServiceCommand($name, true);
            $this->Start($name, "33", $command[0], Utils::GetRootPath(), $command[1]);
        }
    }

    private function RestartVite($reloadPort)
    {
        $child = $this->children["vite"];
        $status = proc_get_status($child["process"]);
        if ($status["running"]) {
            Shell::KillTree($status["pid"]);
        }
        fclose($child["pipe"]);
        proc_close($child["process"]);
        unset($this->children["vite"]);

        $this->StartVite($reloadPort);
    }

    // the same files tirian/vite turns into entries
    private function ViewEntries()
    {
        $folder = Vite::Dir() . "/src/JS/Views";
        if (!is_dir($folder)) {
            return "";
        }

        $files = [];
        foreach (scandir($folder) as $file) {
            if (str_ends_with($file, ".js")) {
                $files[] = $file;
            }
        }
        sort($files);
        return implode(",", $files);
    }

    // php -S says it started on its first line
    private function PhpStarted()
    {
        foreach ($this->children["php"]["held"] as $line) {
            if (str_contains($line, "started")) {
                $this->phpStarted = true;
            }
        }
        return $this->phpStarted;
    }

    private function BuildFailed()
    {
        foreach ($this->children["vite"]["held"] as $line) {
            if (str_contains($line, "Build failed")) {
                return true;
            }
        }
        return false;
    }

    // URL from .env when it points at this port, so cookies end up on the host oauth redirects to
    private function PageUrl($port)
    {
        $url = rtrim(FrameworkConfig::Get("URL"), "/");
        $parts = parse_url($url);
        if (isset($parts["port"]) && $parts["port"] == $port) {
            return $url;
        }
        return "http://127.0.0.1:" . $port;
    }

    private function IsOpen($port)
    {
        $socket = @stream_socket_client("tcp://127.0.0.1:" . $port, $errno, $errstr, 0.2);
        if ($socket === false) {
            return false;
        }
        fclose($socket);
        return true;
    }

    private function Pump($label, $printing)
    {
        $chunk = fread($this->children[$label]["pipe"], 65536);
        if ($chunk === false || $chunk === "") {
            return;
        }

        $buffer = $this->children[$label]["buffer"] . $chunk;
        $lines = explode("\n", $buffer);
        $this->children[$label]["buffer"] = array_pop($lines);

        foreach ($lines as $line) {
            $line = rtrim($line, "\r");
            if ($printing) {
                $this->PrintLine($label, $line);
            } else {
                $this->children[$label]["held"][] = $line;
            }
        }
    }

    // prints what was held back while starting, for when startup fails
    private function Flush()
    {
        foreach ($this->children as $label => $child) {
            foreach ($child["held"] as $line) {
                $this->PrintLine($label, $line);
            }
            $this->children[$label]["held"] = [];
        }
    }

    private function PrintLine($label, $line)
    {
        $color = $this->children[$label]["color"];
        $prefix = "\033[" . $color . "m[" . $label . "]\033[0m ";
        echo $prefix . $line . "\n";
    }

    private function Shutdown()
    {
        foreach ($this->children as $child) {
            $status = proc_get_status($child["process"]);
            if ($status["running"]) {
                Shell::KillTree($status["pid"]);
            }
            fclose($child["pipe"]);
            proc_close($child["process"]);
        }
        $this->children = [];

        if (file_exists(Assets::DevPath())) {
            unlink(Assets::DevPath());
        }
    }
}
