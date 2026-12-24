<?php

namespace Tirian\API;

// owns the queries for its tables, only methods with #[API] are routes
// add a static function ScrubUser($userId) when any of it belongs to a user, harmony user:scrub calls them all
class DataController
{
    // where its routes start, like "tirian/weblate/link", defaults to the snake_cased class name
    public static $path = "";
}
