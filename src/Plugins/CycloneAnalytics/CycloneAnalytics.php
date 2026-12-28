<?php

namespace Tirian\Plugins\CycloneAnalytics;

use RuntimeException;
use Throwable;
use Tirian\API\Response;
use Tirian\App;
use Tirian\Config\FrameworkConfig;
use Tirian\Database\Connection;
use Tirian\DataControllers\TirianUserAgents;
use Tirian\Errors;
use Tirian\Maintenance;
use Tirian\Plugin;
use Tirian\Plugins\Admin\Admin;
use Tirian\Plugins\CycloneAnalytics\DataControllers\TirianCyclone;
use Tirian\Plugins\PageRouter\PageRouter;
use Tirian\Registries\ApiRoutes;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Migrations;
use Tirian\Registries\Tasks;
use Tirian\Registries\Views;
use Tirian\Routing;
use Tirian\Utils\Utils;

// which pages and api routes get used, saved after the visitor already has their response
// the numbers are at /tirian/admin/cyclone when the Admin plugin is on
class CycloneAnalytics extends Plugin
{
    public static $name = "cyclone";
    public static $prefix = "CYCLONE";

    // tirian's own things, same format as the ignore option
    const SKIP = ["/tirian", "/tirian/*", "/api/tirian*", "/api/js_error", "/sw.js", "/media_proxy*"];

    private static $extra = [];
    private static $ignored = false;

    function Register()
    {
        $provider = $this->ProviderClass();
        if (!is_string($provider) || !is_a($provider, CycloneProvider::class, true)) {
            throw new RuntimeException("CycloneAnalytics option 'provider' has to be a class extending Tirian\\Plugins\\CycloneAnalytics\\CycloneProvider");
        }
        if (!is_array($this->Option("ignore", []))) {
            throw new RuntimeException("CycloneAnalytics option 'ignore' has to be a list of paths like ['/health', '/api/internal/*']");
        }

        // empty keeps everything forever
        $this->Key("CYCLONE_KEEP_DAYS", "int");

        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        $this->AddRoot(Tasks::class, __DIR__ . "/Tasks", "Tirian\\Plugins\\CycloneAnalytics\\Tasks");
        $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\CycloneAnalytics\\DataControllers");
        Migrations::OwnTables(["Tirian_Cyclone_Routes", "Tirian_Cyclone_Hits", "Tirian_Cyclone_Salts"]);

        if (Admin::IsEnabled()) {
            $this->AddRoot(Views::class, __DIR__ . "/Views");
            $this->AddRoot(ApiRoutes::class, __DIR__ . "/Api", "Tirian\\Plugins\\CycloneAnalytics\\Api");
            Admin::AddPage("Cyclone", "/tirian/admin/cyclone");

            // the page is already let through, its api isn't
            if (PHP_SAPI != "cli" && str_starts_with($_SERVER['REQUEST_URI'] ?? "/", "/api/tirian/cyclone/")) {
                Maintenance::Bypass();
            }
        }
    }

    function OnRequest()
    {
        App::AfterResponse([self::class, "Record"]);
    }

    // extra info about this request, like Set("theme", "dark"). null takes it out again
    static function Set($name, $value)
    {
        if (!self::IsEnabled()) {
            return;
        }
        if (!self::IsExtraName($name)) {
            throw new RuntimeException("CycloneAnalytics::Set names can only have letters, numbers and _, up to 64 of them");
        }
        if ($value === null) {
            unset(self::$extra[$name]);
            return;
        }
        if (!is_scalar($value)) {
            throw new RuntimeException("CycloneAnalytics::Set $name has to be a string, number or bool");
        }
        self::$extra[$name] = $value;
    }

    // this request doesn't get recorded
    static function Ignore()
    {
        if (!self::IsEnabled()) {
            return;
        }
        self::$ignored = true;
    }

    static function IsExtraName($name)
    {
        return preg_match('/^[A-Za-z0-9_]{1,64}$/D', (string)$name) === 1;
    }

    static function Provider()
    {
        $class = self::Instance()->ProviderClass();
        return new $class();
    }

    static function Record()
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? "GET");
        // a "reload" answer is followed by the browser loading the page normally, that one counts
        if (self::$ignored || $method == "OPTIONS" || PageRouter::$answer === "reload") {
            return;
        }

        $path = explode("?", $_SERVER['REQUEST_URI'] ?? "/", 2)[0];
        if (self::IsSkipped(Routing::$path, $path)) {
            return;
        }

        // with the database down every request would end up in the error reports
        try {
            Connection::getConnection();
        } catch (Throwable $e) {
            error_log("CycloneAnalytics: " . $e->getMessage());
            return;
        }

        $type = "page";
        if (Routing::IsApi()) {
            $type = "api";
        }
        $route = Routing::$path;
        if ($route == "") {
            $route = "Not found";
        }
        $status = (int)http_response_code();
        if (PageRouter::$answer === "redirect") {
            $status = 302;
        }

        $provider = self::Provider();
        $userId = self::UserFrom($provider);
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? "";
        $agent = TirianUserAgents::Get($userAgent)->content;
        [$referrer, $source] = self::CameFrom();

        TirianCyclone::Create([
            "Type" => $type,
            "Method" => self::Text($method, 8),
            "Host" => self::Text(Routing::$host ?? "", 64),
            "Route" => self::Text($route, 255),
            "Time" => (int)$_SERVER['REQUEST_TIME_FLOAT'],
            "Path" => self::Text($path, 500),
            "Status" => $status,
            "Alert" => self::Text(Response::$returnedAlert ?? "", 32),
            "Duration" => max(0, (int)round((App::$finishedAt - $_SERVER['REQUEST_TIME_FLOAT']) * 1000)),
            "User_ID" => $userId,
            "Visitor" => self::Visitor($userId, $userAgent),
            "Agent_ID" => (int)$agent["id"],
            "Country" => self::Country(),
            "Referrer" => $referrer,
            "Source" => $source,
            "Extra" => self::ExtraJson($provider),
        ]);
    }

    private function ProviderClass()
    {
        return $this->Option("provider", CycloneProvider::class);
    }

    private static function IsSkipped($route, $path)
    {
        $patterns = array_merge(self::SKIP, self::Instance()->Option("ignore", []));
        foreach ($patterns as $pattern) {
            if (self::Matches($route, $pattern) || self::Matches($path, $pattern)) {
                return true;
            }
        }
        return false;
    }

    // exact, or a prefix when it ends in *
    private static function Matches($path, $pattern)
    {
        if (str_ends_with($pattern, "*")) {
            return str_starts_with($path, substr($pattern, 0, -1));
        }
        return $path === $pattern;
    }

    private static function Text($value, $limit)
    {
        return mb_substr(mb_scrub((string)$value, "UTF-8"), 0, $limit, "UTF-8");
    }

    // the session can't send cookies anymore and noSession routes can't use it, both throw
    private static function UserFrom($provider)
    {
        try {
            $userId = $provider->UserID();
        } catch (Throwable $e) {
            return null;
        }
        if ($userId === null || $userId === "") {
            return null;
        }
        return self::Text($userId, 64);
    }

    // ips are never saved, and without the day's salt these can't be traced back to one
    private static function Visitor($userId, $userAgent)
    {
        $from = "user\n" . $userId;
        if ($userId === null) {
            $from = TirianCyclone::Salt()->content . "\n" . Utils::ClientIP() . "\n" . $userAgent;
        }
        return substr(hash("sha256", $from), 0, 16);
    }

    // anyone can send the header, so only cloudflare gets believed
    private static function Country()
    {
        $country = $_SERVER['HTTP_CF_IPCOUNTRY'] ?? "";
        if (!Utils::IsCloudflare($_SERVER['REMOTE_ADDR'] ?? "")) {
            return "";
        }
        if ($country == "XX" || !preg_match('/^[A-Z0-9]{2}$/D', $country)) {
            return "";
        }
        return $country;
    }

    // [the other site's host, or the path of the page on this one]
    private static function CameFrom()
    {
        $parts = parse_url($_SERVER['HTTP_REFERER'] ?? "");
        if (!is_array($parts) || !isset($parts["host"])) {
            return ["", ""];
        }

        $host = strtolower($parts["host"]);
        $own = [
            strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? "")),
            strtolower((string)parse_url(FrameworkConfig::Get("URL"), PHP_URL_HOST)),
        ];
        if (in_array($host, $own, true)) {
            return ["", self::Text($parts["path"] ?? "/", 255)];
        }
        return [self::Text($host, 255), ""];
    }

    // what was Set() wins over the provider's
    private static function ExtraJson($provider)
    {
        $extra = [];
        try {
            foreach ($provider->Extra() as $name => $value) {
                if (self::IsExtraName($name) && is_scalar($value)) {
                    $extra[$name] = $value;
                }
            }
        } catch (Throwable $e) {
            // the rest of the hit is still worth saving
            Errors::Report($e);
        }
        foreach (self::$extra as $name => $value) {
            $extra[$name] = $value;
        }
        if (count($extra) == 0) {
            return null;
        }

        foreach ($extra as $name => $value) {
            // sql reads these back as text, so they look the same everywhere
            if (is_bool($value)) {
                $extra[$name] = var_export($value, true);
            }
            if (is_string($value)) {
                $extra[$name] = self::Text($value, 500);
            }
        }

        $json = json_encode($extra, JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        // as much as the column holds
        if (strlen($json) > 65535) {
            return null;
        }
        return $json;
    }
}
