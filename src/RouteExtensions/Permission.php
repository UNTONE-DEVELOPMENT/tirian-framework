<?php

namespace Tirian\RouteExtensions;

use RuntimeException;
use Tirian\Frontend\View;
use Tirian\Permissions;
use Tirian\Plugins\Session\Session;
use Tirian\Registries\RouteExtensions;
use Tirian\RouteExtension;
use Tirian\Routing;
use Tirian\ViewStop;

class Permission extends RouteExtension
{
    public static $key = "permission";
    public static $after = ["requireLogin", "sameOrigin", "csrf"];

    function Parse($args)
    {
        if (count($args) < 1 || !is_string($args[0]) || $args[0] == "") {
            throw new RuntimeException("permission needs a permission, like: permission medal.edit");
        }
        if (count($args) > 2 || (isset($args[1]) && $args[1] !== "unlessBlocked")) {
            throw new RuntimeException("permission only takes unlessBlocked after the permission, like: permission comment.post, unlessBlocked");
        }
    }

    function Before($args)
    {
        if (!Session::LoggedIn()) {
            // through the registry, a site can have its own
            $class = RouteExtensions::Get("requireLogin");
            $requireLogin = new $class();
            $requireLogin->Before([]);
        }

        $default = isset($args[1]);
        if (Session::LoggedIn() && Permissions::Has($args[0], $default)) {
            return;
        }

        if (Routing::IsApi()) {
            throw ViewStop::Message(403, "no_permission", [], "restricted");
        }
        throw new ViewStop(403, null, View::Status(403));
    }
}
