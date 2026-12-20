<?php

namespace Tirian\RouteExtensions;

use RuntimeException;
use Tirian\RouteExtension;

class Cache extends RouteExtension
{
    public static $key = "cache";
    public static $after = ["*"];

    function Parse($args)
    {
        if (count($args) < 1 || !is_int($args[0])) {
            throw new RuntimeException("cache needs seconds, like: cache 3600");
        }
    }

    function Before($args)
    {
        $seconds = $args[0];
        header("Cache-Control: public, max-age=" . $seconds);
        header("Expires: " . gmdate("D, d M Y H:i:s", time() + $seconds) . " GMT");
    }
}
