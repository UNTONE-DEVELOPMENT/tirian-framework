<?php

namespace Tirian\Internals;

use Tirian\Utils\Utils;

class RateLimitStore
{
    static $driver = null;

    // a plugin (Memcache) replaces the store with fn($key, $seconds) returning [count, resetTimestamp]
    static function SetDriver(callable $driver)
    {
        self::$driver = $driver;
    }

    static function Hit($key, $seconds)
    {
        if (self::$driver !== null) {
            return call_user_func(self::$driver, $key, $seconds);
        }
        if (function_exists("apcu_enabled") && apcu_enabled()) {
            return self::HitApcu($key, $seconds);
        }
        return self::HitFile($key, $seconds);
    }

    private static function HitApcu($key, $seconds)
    {
        $key = "tirian_rl_" . $key;
        $expiresKey = $key . "_exp";

        if (apcu_add($key, 1, $seconds)) {
            $reset = time() + $seconds;
            apcu_store($expiresKey, $reset, $seconds);
            return [1, $reset];
        }

        $count = apcu_inc($key);
        $reset = apcu_fetch($expiresKey);
        if ($reset === false) {
            $reset = time() + $seconds;
        }
        return [$count, $reset];
    }

    private static function HitFile($key, $seconds)
    {
        $folder = Utils::GetStoragePath() . "/ratelimit";
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        $file = $folder . "/" . sha1($key) . ".json";
        $handle = fopen($file, "c+");
        flock($handle, LOCK_EX);

        $now = time();
        $data = json_decode(stream_get_contents($handle), true);
        if (!is_array($data) || $data["reset"] <= $now) {
            $data = ["count" => 0, "reset" => $now + $seconds];
        }
        $data["count"]++;

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($data));
        flock($handle, LOCK_UN);
        fclose($handle);

        return [$data["count"], $data["reset"]];
    }
}
