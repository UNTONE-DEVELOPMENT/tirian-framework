<?php

namespace Tirian\Plugins\Session\RouteExtensions;

use Tirian\API\Response;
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
            $status = 401;
            if (!Response::HasAlerts()) {
                $status = 403;
            }
            throw ViewStop::Message($status, "no_permission", [], "logged_out");
        }

        if ($_SERVER['REQUEST_METHOD'] == "GET") {
            Session::RememberPath();
        }
        throw new ViewStop(302, "/login");
    }
}
