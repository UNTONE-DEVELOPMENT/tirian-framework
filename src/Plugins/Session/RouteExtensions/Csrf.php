<?php

namespace Tirian\Plugins\Session\RouteExtensions;

use Tirian\Plugins\Session\Session;
use Tirian\RouteExtension;
use Tirian\ViewStop;

// the frontend sends the token from Session::CsrfToken() in the X-CSRF-Token header
class Csrf extends RouteExtension
{
    public static $key = "csrf";
    public static $after = ["requireLogin"];

    function Before($args)
    {
        // apps send the key in a header, a browser can't be tricked into that
        if (Session::ViaBearer()) {
            return;
        }

        $token = Session::CsrfToken();
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? "";
        if ($token == "" || !hash_equals($token, $sent)) {
            throw ViewStop::Message(403, "no_permission", [], "page_expired");
        }
    }
}
