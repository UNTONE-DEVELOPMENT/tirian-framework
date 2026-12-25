<?php

namespace Tirian\Frontend;

use Tirian\DX\Problem;
use Tirian\Utils\Utils;

// frontend/src/sw.js, tirian/vite builds it into one file in public/dist
// it's served from /sw.js, a service worker only covers what's below its own url
class ServiceWorker
{
    static function Exists()
    {
        return file_exists(Vite::Dir() . "/src/sw.js");
    }

    static function Serve()
    {
        $file = Utils::GetRootPath() . "/public/dist/sw.js";
        if (!file_exists($file)) {
            throw new Problem("The service worker is not built!", "There's a <code>frontend/src/sw.js</code>, but no <code>public/dist/sw.js</code>. Run <code>./harmony dev</code> while working on it, or <code>./harmony build</code> for a one-off build.");
        }

        header("Content-Type: text/javascript; charset=utf-8");
        // browsers check for a new one now and then, a cached copy would keep the old one around
        header("Cache-Control: no-cache");
        readfile($file);
    }
}
