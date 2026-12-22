<?php

namespace Tirian\Plugins\Admin\RouteExtensions;

use Tirian\Frontend\View;
use Tirian\Plugins\Admin\Admin;
use Tirian\Plugins\Session\RouteExtensions\SameOrigin;
use Tirian\RouteExtension;
use Tirian\ViewStop;

// anyone the provider doesn't let in gets the same 404 as a page that isn't there
class TirianAdmin extends RouteExtension
{
    public static $key = "tirianAdmin";

    function Before($args)
    {
        if (!Admin::CanAccess()) {
            throw new ViewStop(404, null, View::Status(404));
        }

        // works without the Session plugin on, sites can have their own login
        $sameOrigin = new SameOrigin();
        $sameOrigin->Before([]);

        header("Cache-Control: private, no-store");
    }
}
