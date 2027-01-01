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
use Tirian\Registries\Migrations;
use Tirian\Registries\Services;
use Tirian\Utils\Utils;

class Dev extends HarmonyCommand
{
    public static $group = "Development";
    public static $usage = "[port]";
    public static $description = "php dev server, a vite watch build and every service";
    public static $allowInvalidConfig = true;

    const RED = "31";
    const GREEN = "32";
    const YELLOW = "33";
    const BLUE = "34";
    const MAGENTA = "35";
    const CYAN = "36";
    const GREY = "90";

    // vite says these on every build, only how it went is worth printing
    const VITE_NOISE = [
        "vite v",
        "watching for file changes",
        "transforming",
        "rendering chunks",
        "computing gzip size",
        "[plugin builtin:vite-reporter]",
        "(!) Some chunks are larger than",
        "- Using dynamic import()",
        "- Use build.rolldownOptions.output.codeSplitting",
        "- Adjust chunk size limit",
    ];

    private $children = [];
    private $labelWidth = 0;
    private $stop = false;
    private $phpStarted = false;
    private $built = false;
    private $buildFailed = false;
    // vite only reads its entries at startup, so a new view script needs a restart
    private $entries = "";
    private $filesCheckedAt = 0;
    private $migrationFiles = "";
    // versions that were already mentioned
    private $pending = [];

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

        // prefixes line up with the longest one
        foreach (array_merge(["tirian", "vite", "php"], array_keys(Services::GetAll())) as $label) {
            $this->labelWidth = max($this->labelWidth, strlen($label) + 2);
        }

        $code = 0;
        try {
            $router = dirname(Utils::GetFrameworkPath()) . "/bin/router.php";
            $php = "exec " . Shell::PhpBinary() . " -S 127.0.0.1:" . $phpPort . " -t " . escapeshellarg(Utils::GetRootPath() . "/public") . " " . escapeshellarg($router);
            // without workers php hangs when a service it waits for loads a page
            $this->Start("php", self::CYAN, $php, Utils::GetRootPath(), ["PHP_CLI_SERVER_WORKERS" => 4]);
            $this->entries = $this->ViewEntries();
            $this->migrationFiles = $this->MigrationFiles();
            $this->Say("Waiting for the first build", self::GREY);
            $this->StartVite($reloadPort);
            $this->StartServices();

            $code = $this->Loop($phpPort, $reloadPort);
        } catch (RuntimeException $e) {
            $this->Say($e->getMessage(), self::RED);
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
        ];
    }

    // returns the exit code
    private function Loop($phpPort, $reloadPort)
    {
        $up = false;
        $ready = false;
        $upAt = 0;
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
                        $this->Pump($label);
                    }
                }
            }

            if (($ready || $this->buildFailed) && microtime(true) - $this->filesCheckedAt > 1) {
                $this->filesCheckedAt = microtime(true);
                $this->CheckEntries($reloadPort);
                if ($ready) {
                    $this->CheckMigrationFiles();
                }
            }

            foreach ($this->children as $label => $child) {
                $status = proc_get_status($child["process"]);
                if (!$status["running"]) {
                    $this->Pump($label);
                    $this->Say("$label stopped (exit code " . $status["exitcode"] . ")", self::RED);
                    return 1;
                }
            }

            if (!$up && $this->phpStarted && $this->built && $this->IsOpen($reloadPort)) {
                $up = true;
                $upAt = microtime(true);
            }
            // services are still talking at this point, a second later the url ends up below that
            if ($up && !$ready && microtime(true) - $upAt > 1) {
                $ready = true;
                $this->SayReady($phpPort);
            }
            // vite keeps watching after a failed build, so this does too
            if (!$up && !$this->buildFailed && time() - $started > 60) {
                $this->Say("Servers did not come up in 60 seconds", self::RED);
                return 1;
            }
        }
        return 0;
    }

    private function SayReady($phpPort)
    {
        $linked = LocalFramework::Target(Utils::GetRootPath());
        if ($linked !== null) {
            $this->Say("Framework linked to $linked", self::GREY);
        }
        $missing = FrameworkConfig::Missing();
        if (count($missing) > 0) {
            $this->Say("Not set in .env: " . implode(", ", $missing), self::YELLOW);
        }
        if (!$this->CheckPending()) {
            $this->Say("Could not check for pending migrations, ./harmony db:status says why", self::YELLOW);
        }
        $this->Say("Ready at " . self::PageUrl($phpPort), self::GREEN);
    }

    private function CheckEntries($reloadPort)
    {
        $entries = $this->ViewEntries();
        if ($entries === $this->entries) {
            return;
        }
        $this->entries = $entries;
        $this->PrintLine("vite", "View scripts changed, restarting", self::GREY);
        $this->RestartVite($reloadPort);
    }

    private function CheckMigrationFiles()
    {
        $files = $this->MigrationFiles();
        if ($files === $this->migrationFiles) {
            return;
        }
        $this->migrationFiles = $files;
        // fails on a half written file, saving it again checks again
        $this->CheckPending();
    }

    // changes when a migration is added or saved
    private function MigrationFiles()
    {
        clearstatcache();
        $files = [];
        foreach (Migrations::Folders() as $folder) {
            if (!is_dir($folder)) {
                continue;
            }
            foreach (scandir($folder) as $file) {
                if (str_ends_with($file, ".php")) {
                    $files[] = $folder . "/" . $file . ":" . @filemtime($folder . "/" . $file);
                }
            }
        }
        return implode(",", $files);
    }

    // false when db:status failed. its own process, php can't load a migration again after it's edited or renamed
    private function CheckPending()
    {
        if (FrameworkConfig::Get("DB_HOST") == "") {
            return true;
        }

        $result = Shell::Capture(escapeshellarg(Shell::PhpBinary()) . " harmony db:status", Utils::GetRootPath());
        if ($result[0] != 0) {
            return false;
        }

        preg_match_all('/^\s*down\s+(\d+)/m', $result[1], $matches);
        $new = array_diff($matches[1], $this->pending);
        $this->pending = $matches[1];
        if (count($new) == 0) {
            return true;
        }

        $count = count($this->pending);
        $text = "$count pending migrations";
        if ($count == 1) {
            $text = "1 pending migration";
        }
        $this->Say($text . ", run ./harmony db:migrate", self::RED);
        return true;
    }

    private function StartVite($reloadPort)
    {
        $this->Start("vite", self::MAGENTA, "exec " . Vite::Command("build --watch"), Vite::Dir(), array_merge(Vite::Env(), ["TIRIAN_RELOAD_PORT" => $reloadPort]));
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
            $this->Start($name, self::YELLOW, $command[0], Utils::GetRootPath(), $command[1]);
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

    // URL from .env when it points at this port, so cookies end up on the host oauth redirects to
    static function PageUrl($port)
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

    private function Pump($label)
    {
        $chunk = fread($this->children[$label]["pipe"], 65536);
        if ($chunk === false || $chunk === "") {
            return;
        }

        $buffer = $this->children[$label]["buffer"] . $chunk;
        $lines = explode("\n", $buffer);
        $this->children[$label]["buffer"] = array_pop($lines);

        foreach ($lines as $line) {
            $line = rtrim($line);
            if ($line == "") {
                continue;
            }
            if ($label == "vite") {
                $this->ViteLine($line);
            } elseif ($label == "php") {
                $this->PhpLine($line);
            } else {
                $this->ServiceLine($label, $line);
            }
        }
    }

    private function ViteLine($line)
    {
        if (str_starts_with($line, "build started")) {
            $this->buildFailed = false;
            return;
        }
        if (preg_match('/^built in (\d+)ms/', $line, $match)) {
            $time = $match[1] . "ms";
            if ((int)$match[1] >= 1000) {
                $time = round((int)$match[1] / 1000, 2) . "s";
            }
            $this->built = true;
            $this->PrintLine("vite", "Built in " . $time, self::GREEN);
            return;
        }
        if (str_starts_with($line, "Build failed")) {
            $this->buildFailed = true;
        }
        // everything up to the next build is the error
        if ($this->buildFailed) {
            $this->PrintLine("vite", $line, self::RED);
            return;
        }

        foreach (self::VITE_NOISE as $noise) {
            if (str_starts_with($line, $noise)) {
                return;
            }
        }
        if (str_ends_with($line, "modules transformed.")) {
            return;
        }
        // the list of built files
        if (preg_match('/^\S+\s+[\d.,]+ kB/', $line)) {
            return;
        }
        $this->PrintLine("vite", $line);
    }

    private function PhpLine($line)
    {
        if (preg_match('/Development Server \(.+\) started$/', $line)) {
            $this->phpStarted = true;
            return;
        }
        // one of each for every connection
        if (preg_match('/ (Accepted|Closing)$/', $line)) {
            return;
        }

        $line = preg_replace('/^(\[\d+\] )?\[\w{3} \w{3} [\d ]\d [\d:]{8} \d{4}\] /', "", $line);
        $color = null;
        if (preg_match('/^(PHP )?(Fatal|Parse|Core|Compile|Recoverable fatal) error: /', $line) || preg_match('/ \[5\d\d\]: /', $line)) {
            $color = self::RED;
        } elseif (preg_match('/^(PHP )?(Warning|Notice|Deprecated): /', $line) || preg_match('/ \[4\d\d\]: /', $line)) {
            $color = self::YELLOW;
        } elseif (preg_match('/ \[[23]\d\d\]: /', $line)) {
            $color = self::GREY;
        }
        $this->PrintLine("php", $line, $color);
    }

    // Service.Log puts the name in front too, once is enough
    private function ServiceLine($label, $line)
    {
        $line = preg_replace('/^(\033\[[\d;]*m)?\s*\[' . preg_quote($label, "/") . '\]\033\[0m /', "", $line);
        $this->PrintLine($label, $line);
    }

    // dev's own lines
    private function Say($text, $color = null)
    {
        $this->Write("tirian", self::BLUE, $text, $color);
    }

    private function PrintLine($label, $line, $color = null)
    {
        $this->Write($label, $this->children[$label]["color"], $line, $color);
    }

    private function Write($label, $labelColor, $text, $color)
    {
        if ($color !== null) {
            $text = "\033[" . $color . "m" . $text . "\033[0m";
        }
        $tag = str_pad("[" . $label . "]", $this->labelWidth, " ", STR_PAD_LEFT);
        echo "\033[" . $labelColor . "m" . $tag . "\033[0m " . $text . "\n";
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
