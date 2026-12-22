<?php

namespace Tirian\Internals;

use Tirian\Registries\Services;
use Tirian\Utils\Utils;

// reads what services/src/Runner.js writes to storage/services every few seconds
class ServiceStatus
{
    // a service that hasn't written for this long is gone or stuck
    const SEEN_SECONDS = 20;

    static function All()
    {
        $services = [];
        foreach (Services::GetAll() as $name => $folder) {
            $services[] = self::Get($name);
        }
        return $services;
    }

    static function Get($name)
    {
        $status = ["name" => $name, "alive" => false, "started" => null, "seen" => null, "problem" => null];

        $file = Utils::GetStoragePath() . "/services/" . $name . ".json";
        if (!file_exists($file)) {
            return $status;
        }
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data)) {
            return $status;
        }

        $status["started"] = $data["started"];
        $status["seen"] = $data["seen"];
        $status["problem"] = $data["problem"] ?? null;
        $status["alive"] = time() - $data["seen"] <= self::SEEN_SECONDS;
        return $status;
    }
}
