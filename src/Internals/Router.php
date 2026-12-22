<?php

namespace Tirian\Internals;

// bramus decodes the url before it cuts the query off, so /wiki/what%3F lost its question mark
class Router extends \Bramus\Router\Router
{
    public function getCurrentUri()
    {
        $uri = explode("?", $_SERVER['REQUEST_URI'], 2)[0];
        return "/" . trim(rawurldecode($uri), "/");
    }
}
