<?php

namespace Tirian\Internals;

class RateLimitStore
{
    static $driver = null;

    // Memcache sets this, fn($key, $seconds) returning [count, resetTimestamp]
    static function SetDriver(callable $driver)
    {
        self::$driver = $driver;
    }

    // without a driver there are no rate limits
    static function Hit($key, $seconds)
    {
        if (self::$driver === null) {
            return [0, time() + $seconds];
        }
        return call_user_func(self::$driver, $key, $seconds);
    }
}
