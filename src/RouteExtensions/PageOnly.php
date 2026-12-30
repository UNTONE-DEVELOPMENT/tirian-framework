<?php

namespace Tirian\RouteExtensions;

use Tirian\RouteExtension;
use Tirian\ViewStop;

// only for someone opening the page, for ones that do something like /logout
// without it an image in a comment can point there, and it runs for everyone who sees it
class PageOnly extends RouteExtension
{
    public static $key = "pageOnly";
    public static $before = ["*"];

    // empty is fetch, the page router uses that
    const ALLOWED = ["document", "iframe", "empty"];

    function Before($args)
    {
        // old browsers don't send it
        $dest = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? "document";
        if (!in_array($dest, self::ALLOWED, true)) {
            throw ViewStop::Message(403, "no_permission");
        }
    }
}
