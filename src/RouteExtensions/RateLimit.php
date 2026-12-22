<?php

namespace Tirian\RouteExtensions;

use RuntimeException;
use Tirian\Internals\RateLimitStore;
use Tirian\Routing;
use Tirian\RouteExtension;
use Tirian\Utils\Utils;
use Tirian\ViewStop;

class RateLimit extends RouteExtension
{
    public static $key = "rateLimit";
    public static $before = ["*"];

    function Parse($args)
    {
        if (count($args) < 2 || !is_int($args[0]) || !is_int($args[1])) {
            throw new RuntimeException("rateLimit needs a count and seconds, like: rateLimit 20, 60");
        }
    }

    function Before($args)
    {
        $count = $args[0];
        $seconds = $args[1];

        $bucket = Routing::$path;
        if (isset($args[2])) {
            $bucket = $args[2];
        }

        $result = RateLimitStore::Hit($bucket . ":" . Utils::ClientIP(), $seconds);

        if ($result[0] > $count) {
            $retry = max(1, $result[1] - time());
            throw ViewStop::Message(429, "rate_limited", ["Retry-After" => $retry], "rate_limited");
        }
    }
}
