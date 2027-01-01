<?php

namespace Tirian\Plugins\UntoneLogin\Api;

use Tirian\API\API;
use Tirian\API\ApiRoutes;
use Tirian\Plugins\UntoneLogin\UntoneLogin as Plugin;

// /api/untone_login/...
class UntoneLogin extends ApiRoutes
{
    public static $path = "untone_login";

    // someone picking an account can be logged out, so there's no csrf token yet
    #[API(path: 'switch', route: ['sameOrigin', 'rateLimit' => [30, 60]])]
    function SwitchAccount()
    {
        return Plugin::SwitchTo((string)($_POST["id"] ?? ""), $_POST["next"] ?? null);
    }
}
