<?php

namespace Tirian\API;

// the routes of one part of /api, they live in site/Routes/Api. only methods with #[API] are routes
// they read the request and hand it to a data controller, no queries in here
class ApiRoutes
{
    // where its routes start, like "tirian/weblate/link", defaults to the snake_cased folders and class name
    public static $path = "";
}
