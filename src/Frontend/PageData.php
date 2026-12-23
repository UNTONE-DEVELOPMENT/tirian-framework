<?php

namespace Tirian\Frontend;

use RuntimeException;

// data for the page's js, as <script type="application/json" page-data="key">
// print it with View::PageData, the js side is PageData("key")
class PageData
{
    // what this page printed so far
    private static $keys = [];

    static function Reset()
    {
        self::$keys = [];
    }

    static function Tag($key, $data)
    {
        // js only finds the first one
        if (in_array($key, self::$keys)) {
            throw new RuntimeException("Page data '$key' is already on this page, a layout and a view can't use the same key");
        }
        self::$keys[] = $key;
        return '<script type="application/json" page-data="' . e($key) . '">' . self::Encode($data) . "</script>\n";
    }

    // json that's safe inside a script tag
    static function Encode($data)
    {
        return json_encode($data, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
