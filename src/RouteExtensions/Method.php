<?php

namespace Tirian\RouteExtensions;

use RuntimeException;
use Tirian\RouteExtension;
use Tirian\ViewStop;

class Method extends RouteExtension
{
    public static $key = "method";
    public static $before = ["*"];

    function Parse($args)
    {
        if (count($args) == 0) {
            throw new RuntimeException("method needs at least one http method, like: method GET, POST");
        }
    }

    function Before($args)
    {
        $current = $_SERVER['REQUEST_METHOD'];
        if ($current == "HEAD") {
            $current = "GET";
        }

        $allowed = [];
        foreach ($args as $method) {
            $allowed[] = strtoupper($method);
        }

        if (!in_array($current, $allowed)) {
            throw ViewStop::Message(405, "method_not_allowed", ["Allow" => implode(", ", $allowed)]);
        }
    }
}
