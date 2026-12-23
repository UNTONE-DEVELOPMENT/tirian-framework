<?php

namespace Tirian\RouteExtensions;

use RuntimeException;
use Tirian\RouteExtension;

// lets other sites' js read the response. cookies are never allowed along, use a bearer token
class Cors extends RouteExtension
{
    public static $key = "cors";
    // before everything, so an error can be read too
    public static $before = ["*", "method", "rateLimit", "noSession", "sameOrigin", "requireLogin", "csrf"];

    function Parse($args)
    {
        if (count($args) == 0) {
            throw new RuntimeException("cors needs * or a list of origins, like: cors https://example.com");
        }
    }

    function Before($args)
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? "";

        if (in_array("*", $args)) {
            header("Access-Control-Allow-Origin: *");
        } else {
            header("Vary: Origin", false);
            if (!in_array($origin, $args)) {
                return;
            }
            header("Access-Control-Allow-Origin: " . $origin);
        }

        if ($_SERVER['REQUEST_METHOD'] == "OPTIONS") {
            header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
            header("Access-Control-Allow-Headers: Authorization, Content-Type");
            header("Access-Control-Max-Age: 86400");
        }
    }
}
