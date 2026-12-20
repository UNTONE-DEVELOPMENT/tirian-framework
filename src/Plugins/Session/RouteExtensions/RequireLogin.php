<?php

namespace Tirian\Plugins\Session\RouteExtensions;

use Tirian\Plugins\Session\Session;
use Tirian\Routing;
use Tirian\RouteExtension;
use Tirian\ViewStop;

class RequireLogin extends RouteExtension
{
    public static $key = "requireLogin";

    function Before($args)
    {
        if (Session::LoggedIn()) {
            return;
        }

        if (Routing::IsApi()) {
            throw ViewStop::Message(403, "no_permission");
        }

        if ($_SERVER['REQUEST_METHOD'] == "GET") {
            Session::RememberPath();
        }
        throw new ViewStop(302, "/login");
    }
}
