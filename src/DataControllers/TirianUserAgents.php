<?php

namespace Tirian\DataControllers;

use DeviceDetector\DeviceDetector;
use Tirian\API\Response;
use Tirian\Data\DataController;
use Tirian\Database\Connection;
use Tirian\DX\Problem;

// every user agent that has been looked at, so each one is only picked apart once
class TirianUserAgents extends DataController
{
    const LENGTH = 500;

    static function Get($userAgent)
    {
        $userAgent = (string)$userAgent;
        $response = self::GetMany([$userAgent]);
        return new Response(true, "", $response->content[$userAgent]);
    }

    // user agent => the same as Get
    static function GetMany($userAgents)
    {
        $hashes = [];
        $cut = [];
        foreach ($userAgents as $userAgent) {
            $userAgent = (string)$userAgent;
            $short = mb_substr(mb_scrub($userAgent, "UTF-8"), 0, self::LENGTH, "UTF-8");
            $hash = hash("sha256", $short);
            $hashes[$userAgent] = $hash;
            $cut[$hash] = $short;
        }
        if (count($cut) == 0) {
            return new Response(true, "", []);
        }

        $known = self::Find(array_keys($cut));
        $missing = array_diff_key($cut, $known);
        if (count($missing) > 0) {
            foreach ($missing as $hash => $userAgent) {
                self::Save($hash, $userAgent);
            }
            // selected again instead of using the insert id, another request can have been first
            $known += self::Find(array_keys($missing));
        }

        $result = [];
        foreach ($hashes as $userAgent => $hash) {
            $result[$userAgent] = $known[$hash];
        }
        return new Response(true, "", $result);
    }

    // hash => user agent info, only the ones that are saved
    private static function Find($hashes)
    {
        $placeholders = implode(", ", array_fill(0, count($hashes), "?"));
        $rows = Connection::execSelect("SELECT ID, Hash, Browser, Browser_Version, OS, Device, Is_Bot
            FROM Tirian_User_Agents WHERE Hash IN ($placeholders)", str_repeat("s", count($hashes)), $hashes);

        $found = [];
        foreach ($rows as $row) {
            $found[$row["Hash"]] = [
                "id" => (int)$row["ID"],
                "browser" => $row["Browser"],
                "version" => $row["Browser_Version"],
                "os" => $row["OS"],
                "device" => $row["Device"],
                "bot" => (bool)$row["Is_Bot"],
            ];
        }
        return $found;
    }

    private static function Save($hash, $userAgent)
    {
        if (!class_exists(DeviceDetector::class)) {
            throw new Problem("matomo/device-detector isn't installed", "Run <code>composer require matomo/device-detector</code> in the site, it's needed until the framework release that brings it along.");
        }

        $detector = new DeviceDetector($userAgent);
        $detector->parse();

        $browser = "";
        $version = "";
        $os = "";
        $device = "";
        $bot = $detector->isBot();
        if ($bot) {
            // for bots the browser column has their name
            $browser = $detector->getBot()["name"] ?? "";
        } else {
            $browser = $detector->getClient()["name"] ?? "";
            $version = explode(".", $detector->getClient()["version"] ?? "")[0];
            $os = $detector->getOs()["name"] ?? "";
            $device = $detector->getDeviceName();
            // scripts, and nothing a person uses sends no user agent
            $bot = $userAgent == "" || $detector->isLibrary();
        }

        Connection::execOperation(
            "INSERT IGNORE INTO Tirian_User_Agents (Hash, User_Agent, Browser, Browser_Version, OS, Device, Is_Bot) VALUES (?, ?, ?, ?, ?, ?, ?)",
            "ssssssi",
            [$hash, $userAgent, mb_substr($browser, 0, 64), mb_substr($version, 0, 16), mb_substr($os, 0, 64), mb_substr($device, 0, 32), (int)$bot]
        );
    }
}
