<?php

namespace Tirian\Plugins\Session\RouteExtensions;

use Tirian\Plugins\Session\Session;
use Tirian\RouteExtension;

// the page never touches the session, so it can be cached and sends no cookie
class NoSession extends RouteExtension
{
    public static $key = "noSession";
    public static $before = ["*"];

    function Before($args)
    {
        Session::Block();
    }
}
