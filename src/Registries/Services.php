<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

// bun services: every folder with an index.js, site/Services/Websocket is Websocket
class Services extends FileRegistry
{
    protected static function DefaultRoots()
    {
        return [[Utils::GetSitePath() . "/Services", null]];
    }

    protected static function Scan($root)
    {
        $entries = [];
        if (!is_dir($root[0])) {
            return $entries;
        }

        $items = scandir($root[0]);
        sort($items);
        foreach ($items as $item) {
            if ($item == "." || $item == "..") {
                continue;
            }
            $folder = $root[0] . "/" . $item;
            if (!is_dir($folder) || !file_exists($folder . "/index.js")) {
                continue;
            }
            $entries[$item] = Utils::CleanPath($folder);
        }
        return $entries;
    }
}
