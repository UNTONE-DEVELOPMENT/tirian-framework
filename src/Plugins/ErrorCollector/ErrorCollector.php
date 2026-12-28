<?php

namespace Tirian\Plugins\ErrorCollector;

use Throwable;
use Tirian\Errors;
use Tirian\Frontend\Vite;
use Tirian\Plugin;
use Tirian\Plugins\Admin\Admin;
use Tirian\Plugins\Session\Session;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Migrations;
use Tirian\Registries\Services;
use Tirian\Registries\Views;
use Tirian\Utils\Utils;

// php, js, task and service errors in one place, live in discord when there's a webhook
// everything is only added to a queue file here, so it works with the database down too
// the ErrorCollector service saves them and talks to discord
class ErrorCollector extends Plugin
{
    public static $prefix = "ERRORS";

    // the service isn't reading the queue if it gets this big
    const QUEUE_LIMIT = 20000000;

    function Register()
    {
        // can be empty in dev, then nothing goes to discord
        $this->Key("ERRORS_WEBHOOK", "string", required: true);

        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        $this->AddRoot(Services::class, __DIR__ . "/Services");
        $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\ErrorCollector\\DataControllers");
        Migrations::OwnTables(["Tirian_Errors", "Tirian_Error_Events", "Tirian_Error_Traces"]);
        Vite::KeepSourceMaps();

        if (Admin::IsEnabled()) {
            $this->AddRoot(Views::class, __DIR__ . "/Admin/Views");
            $this->AddRoot(DataControllers::class, __DIR__ . "/Admin/DataControllers", "Tirian\\Plugins\\ErrorCollector\\Admin\\DataControllers");
            Admin::AddPage("Errors", "/tirian/admin/errors");
        }

        Errors::Listen([self::class, "Collect"]);
    }

    // catches js errors, View::EmbedTags prints it. inline so it's there before any bundle loads
    static function ScriptTag()
    {
        return "<script>\n" . file_get_contents(__DIR__ . "/reporter.js") . "</script>\n";
    }

    static function Collect($e, $kind, $where)
    {
        $record = [
            "kind" => $kind,
            "type" => get_class($e),
            "message" => $e->getMessage(),
            "file" => self::ShortPath($e->getFile()),
            "line" => $e->getLine(),
            "trace" => self::Trace($e),
            "url" => $where,
        ];
        if (PHP_SAPI != "cli") {
            $record = array_merge($record, self::RequestInfo());
        }
        self::Queue($record);
    }

    static function RequestInfo()
    {
        return [
            // no query string, those can have login codes in them
            "url" => (string)parse_url($_SERVER['REQUEST_URI'] ?? "/", PHP_URL_PATH),
            "method" => $_SERVER['REQUEST_METHOD'] ?? "",
            "userAgent" => $_SERVER['HTTP_USER_AGENT'] ?? "",
            "user" => self::UserID(),
        ];
    }

    // the session itself may be what's broken
    private static function UserID()
    {
        if (!Session::IsEnabled()) {
            return null;
        }
        try {
            return Session::UserID();
        } catch (Throwable $e) {
            return null;
        }
    }

    static function Queue($record)
    {
        $record["time"] = time();

        $folder = Utils::GetStoragePath() . "/errors";
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
            // the web server, cron and services are often different users
            chmod($folder, 0777);
        }

        $file = $folder . "/queue.ndjson";
        $created = !file_exists($file);
        if (!$created && filesize($file) > self::QUEUE_LIMIT) {
            return;
        }

        $line = json_encode($record, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
        if ($created) {
            @chmod($file, 0666);
        }
    }

    // written out by hand, php's own version has the arguments in it and those can be passwords
    private static function Trace($e)
    {
        $lines = [];
        while ($e !== null) {
            $lines[] = get_class($e) . ": " . $e->getMessage();
            $lines[] = "  at " . self::ShortPath($e->getFile()) . ":" . $e->getLine();
            foreach ($e->getTrace() as $frame) {
                $lines[] = "  at " . self::Frame($frame);
            }

            $e = $e->getPrevious();
            if ($e !== null) {
                $lines[] = "";
                $lines[] = "Caused by";
            }
        }
        return implode("\n", $lines);
    }

    private static function Frame($frame)
    {
        $place = "php itself";
        if (isset($frame["file"])) {
            $place = self::ShortPath($frame["file"]) . ":" . $frame["line"];
        }

        $function = $frame["function"];
        if (isset($frame["class"])) {
            $function = $frame["class"] . $frame["type"] . $function;
        }
        return $place . " in " . $function . "()";
    }

    private static function ShortPath($file)
    {
        $file = Utils::CleanPath($file);
        $root = Utils::GetRootPath() . "/";
        if (str_starts_with($file, $root)) {
            return substr($file, strlen($root));
        }

        $framework = dirname(Utils::GetFrameworkPath()) . "/";
        if (str_starts_with($file, $framework)) {
            return "vendor/tirian/framework/" . substr($file, strlen($framework));
        }
        return $file;
    }
}
