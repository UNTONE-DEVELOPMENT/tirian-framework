<?php

namespace Tirian\Plugins\Session\RouteExtensions;

use Tirian\Config\FrameworkConfig;
use Tirian\RouteExtension;
use Tirian\ViewStop;

// blocks requests that come from another site, state changing methods need an Origin or Referer
class SameOrigin extends RouteExtension
{
    public static $key = "sameOrigin";
    public static $before = ["requireLogin", "csrf"];

    function Before($args)
    {
        $method = $_SERVER['REQUEST_METHOD'];
        if ($method == "GET" || $method == "HEAD" || $method == "OPTIONS") {
            return;
        }

        $source = $_SERVER['HTTP_ORIGIN'] ?? "";
        if ($source == "" || $source == "null") {
            $source = $_SERVER['HTTP_REFERER'] ?? "";
        }
        if ($source == "") {
            throw ViewStop::Message(403, "no_permission", [], "restricted");
        }

        $parts = parse_url($source);
        if (!isset($parts["host"])) {
            throw ViewStop::Message(403, "no_permission", [], "restricted");
        }
        $host = $parts["host"];
        if (isset($parts["port"])) {
            $host .= ":" . $parts["port"];
        }

        foreach ($this->Allowed() as $allowed) {
            if (strtolower($host) == strtolower($allowed)) {
                return;
            }
        }
        throw ViewStop::Message(403, "no_permission", [], "restricted");
    }

    // the host the request was sent to, and the host from URL
    private function Allowed()
    {
        $allowed = [];
        if (isset($_SERVER['HTTP_HOST'])) {
            $allowed[] = $_SERVER['HTTP_HOST'];
        }

        $url = parse_url(FrameworkConfig::Get("URL"));
        if (isset($url["host"])) {
            $host = $url["host"];
            if (isset($url["port"])) {
                $host .= ":" . $url["port"];
            }
            $allowed[] = $host;
        }
        return $allowed;
    }
}
