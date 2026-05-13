<?php

namespace Tirian\Internals;

use Tirian\Utils;

class View
{
    static $currentContent = "";
    static $renderNext = null;
    static function Render($path)
    {
        error_log("Rendering: " . $path);
        ob_start();
        include $path;
        $content = ob_get_contents();
        ob_end_clean();

        self::$currentContent = $content;
        if (self::$renderNext != null) {
            $path = self::$renderNext;
            self::$renderNext = null;
            return self::Render($path);
        } else {
            return self::$currentContent;
        }
    }
    static function Layout($layoutFile) {
        self::$renderNext = Utils::GetAppPath() . '/views/' . $layoutFile;
    }
}