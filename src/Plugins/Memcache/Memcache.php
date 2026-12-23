<?php

namespace Tirian\Plugins\Memcache;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Config\Project;
use Tirian\Database\Connection;
use Tirian\Debug\Timings;
use Tirian\Internals\RateLimitStore;
use Tirian\Plugin;

// backs the execSelect cache and rate limits, works with ext-memcached or ext-memcache
class Memcache extends Plugin
{
    private $client = null;
    private $failed = false;

    function Register()
    {
        $this->Key("MEMCACHE_HOST", "string", default: "127.0.0.1");
        $this->Key("MEMCACHE_PORT", "int", default: 11211);
        $this->Key("MEMCACHE_PREFIX", "string", default: "");

        if (!class_exists("Memcached") && !class_exists("Memcache")) {
            throw new RuntimeException("Memcache plugin needs the memcached or memcache php extension");
        }

        Connection::SetCache([self::class, "Get"], [self::class, "Set"]);
        RateLimitStore::SetDriver([self::class, "RateLimit"]);
    }

    // false on a miss
    static function Get($key)
    {
        $client = self::Instance()->Client();
        if ($client === null) {
            return false;
        }
        return $client->get(self::Instance()->Prefixed($key));
    }

    static function Set($key, $value, $seconds = 0)
    {
        $client = self::Instance()->Client();
        if ($client === null) {
            return false;
        }
        return self::Instance()->Store($client, "set", self::Instance()->Prefixed($key), $value, $seconds);
    }

    static function Delete($key)
    {
        $client = self::Instance()->Client();
        if ($client === null) {
            return false;
        }
        return $client->delete(self::Instance()->Prefixed($key));
    }

    // what's cached, or what $callback returns. null isn't cached, and with the plugin off it always runs
    static function Layer($key, $callback, $seconds = 60)
    {
        if (!self::IsEnabled()) {
            return $callback();
        }

        $timing = new Timings("cache get");
        $timing->SetDescription(e($key));
        $value = self::Get($key);
        $timing->Finish();
        if ($value !== false) {
            return $value;
        }

        $value = $callback();
        if ($value !== null) {
            $timing = new Timings("cache set");
            $timing->SetDescription(e($key));
            self::Set($key, $value, $seconds);
            $timing->Finish();
        }
        return $value;
    }

    // fixed window counter, returns [count, resetTimestamp]
    static function RateLimit($key, $seconds)
    {
        $plugin = self::Instance();
        $client = $plugin->Client();
        if ($client === null) {
            // memcache is down, let the request through
            return [0, time() + $seconds];
        }

        $counter = $plugin->Prefixed("rl_" . sha1($key));
        $expires = $counter . "_exp";

        if ($plugin->Store($client, "add", $counter, 1, $seconds)) {
            $reset = time() + $seconds;
            $plugin->Store($client, "set", $expires, $reset, $seconds);
            return [1, $reset];
        }

        $count = $client->increment($counter);
        if ($count === false) {
            $count = 1;
        }
        $reset = $client->get($expires);
        if ($reset === false) {
            $reset = time() + $seconds;
        }
        return [$count, $reset];
    }

    function Prefixed($key)
    {
        $prefix = FrameworkConfig::Get("MEMCACHE_PREFIX");
        if ($prefix == "") {
            $prefix = Project::Name();
        }
        // memcache keys can't have spaces and stop at 250 characters
        return "tirian_" . sha1($prefix . ":" . $key);
    }

    // the two extensions order the arguments differently
    function Store($client, $method, $key, $value, $seconds)
    {
        if ($client instanceof \Memcached) {
            return $client->$method($key, $value, $seconds);
        }
        return $client->$method($key, $value, 0, $seconds);
    }

    // connects on first use, null when the server can't be reached
    function Client()
    {
        if ($this->client !== null || $this->failed) {
            return $this->client;
        }

        $host = FrameworkConfig::Get("MEMCACHE_HOST");
        $port = FrameworkConfig::Get("MEMCACHE_PORT");

        if (class_exists("Memcached")) {
            $client = new \Memcached();
            $client->addServer($host, $port);
            $stats = $client->getStats();
            if (!isset($stats[$host . ":" . $port]) || $stats[$host . ":" . $port]["pid"] < 0) {
                $this->failed = true;
                error_log("Tirian: memcache at $host:$port is not reachable");
                return null;
            }
            $this->client = $client;
            return $client;
        }

        $client = new \Memcache();
        if (!@$client->connect($host, $port)) {
            $this->failed = true;
            error_log("Tirian: memcache at $host:$port is not reachable");
            return null;
        }
        $this->client = $client;
        return $client;
    }
}
