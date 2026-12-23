<?php

namespace Tirian\RouteExtensions;

use RuntimeException;
use Tirian\Plugins\PageRouter\PageRouter;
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
        $visibility = "public";
        // half a page, a cdn would hand it to everyone
        if (PageRouter::IsPartial()) {
            $visibility = "private";
        }
        header("Cache-Control: " . $visibility . ", max-age=" . $seconds);
        header("Expires: " . gmdate("D, d M Y H:i:s", time() + $seconds) . " GMT");
    }
}
