<?php

namespace Tirian\Utils;

use Tirian\Config\Project;

class Utils
{
    // from https://www.cloudflare.com/ips/
    const CLOUDFLARE_RANGES = [
        "173.245.48.0/20", "103.21.244.0/22", "103.22.200.0/22", "103.31.4.0/22",
        "141.101.64.0/18", "108.162.192.0/18", "190.93.240.0/20", "188.114.96.0/20",
        "197.234.240.0/22", "198.41.128.0/17", "162.158.0.0/15", "104.16.0.0/13",
        "104.24.0.0/14", "172.64.0.0/13", "131.0.72.0/22",
        "2400:cb00::/32", "2606:4700::/32", "2803:f800::/32", "2405:b500::/32",
        "2405:8100::/32", "2a06:98c0::/29", "2c0f:f248::/32",
    ];

    static function CleanPath($path)
    {
        return str_replace("\\", "/", $path);
    }

    static function GetRootPath()
    {
        return Project::Root();
    }

    // the framework's own src folder
    static function GetFrameworkPath()
    {
        return self::CleanPath(dirname(__DIR__));
    }

    // everything tirian reads from a site
    static function GetSitePath()
    {
        return self::GetRootPath() . "/site";
    }

    static function GetRoutesPath()
    {
        return self::GetSitePath() . "/Routes";
    }

    static function GetContentPath()
    {
        return self::GetSitePath() . "/Content";
    }

    static function GetDatabasePath()
    {
        return self::GetSitePath() . "/Database";
    }

    static function GetStoragePath()
    {
        return self::GetRootPath() . "/storage";
    }

    // the visitor's ip, cloudflare's header only counts when the request really came through cloudflare
    static function ClientIP()
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? "unknown";
        if (isset($_SERVER['HTTP_CF_CONNECTING_IP']) && self::IsCloudflare($remote)) {
            return $_SERVER['HTTP_CF_CONNECTING_IP'];
        }
        return $remote;
    }

    static function IsCloudflare($ip)
    {
        $address = @inet_pton($ip);
        if ($address === false) {
            return false;
        }

        foreach (self::CLOUDFLARE_RANGES as $range) {
            [$subnet, $bits] = explode("/", $range);
            $subnet = inet_pton($subnet);
            if (strlen($subnet) != strlen($address)) {
                continue;
            }

            // whole bytes first, then the leftover bits
            $bytes = intdiv((int)$bits, 8);
            $leftover = (int)$bits % 8;
            if (substr($address, 0, $bytes) != substr($subnet, 0, $bytes)) {
                continue;
            }
            if ($leftover > 0) {
                $mask = (0xFF << (8 - $leftover)) & 0xFF;
                if ((ord($address[$bytes]) & $mask) != (ord($subnet[$bytes]) & $mask)) {
                    continue;
                }
            }
            return true;
        }
        return false;
    }

    // GettingStarted is getting_started, UIKit is ui_kit
    static function SnakeCase($text)
    {
        $text = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $text);
        $text = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', $text);
        return strtolower($text);
    }
}
