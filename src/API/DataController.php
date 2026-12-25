<?php

namespace Tirian\API;

// TODO: the old kind with routes in it, sites are moving to Tirian\Data\DataController and Tirian\API\ApiRoutes
// owns the queries for its tables, only methods with #[API] are routes
// add a static function ScrubUser($userId) when any of it belongs to a user, harmony user:scrub calls them all
class DataController
{
    // where its routes start, like "tirian/weblate/link", defaults to the snake_cased folders and class name
    public static $path = "";
}
