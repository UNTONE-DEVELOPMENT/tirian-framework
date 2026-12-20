<?php

namespace Tirian;

class RouteExtension
{
    // name used in route blocks and attributes
    public static $key = "";
    // keys this runs before ("*" = before everything that isn't "*")
    public static $before = [];
    // keys this runs after ("*" = after everything that isn't "*")
    public static $after = [];

    // optional, validate args at parse time
    function Parse($args)
    {
    }

    // runs before the page executes, throw a ViewStop to block
    function Before($args)
    {
    }
}
