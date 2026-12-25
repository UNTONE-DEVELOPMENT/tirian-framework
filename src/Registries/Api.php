<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class Api extends Views
{
    protected static function DefaultRoots()
    {
        return [[Utils::GetRoutesPath() . "/Api", null]];
    }

    // same as views, but everything lives under /api
    protected static function Entry($file, $root)
    {
        if (ApiRoutes::IsClass($file)) {
            return null;
        }
        $entry = parent::Entry($file, $root);
        $path = $entry[0];
        if ($path == "/") {
            $path = "";
        }
        return ["/api" . $path, $file];
    }
}
