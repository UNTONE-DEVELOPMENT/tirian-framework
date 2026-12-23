<?php

use Tirian\Plugins\Translations\Translations;

// message and context have to be plain strings, translations:extract reads them from the code

if (!function_exists('tr')) {
    // translated and html escaped, <0>link</0> in the message wraps in $tags[0], <0/> drops $tags[0] in as is
    function tr($message, $values = null, $context = null, $tags = [])
    {
        return Translations::Html($message, $values, $context, $tags);
    }
}

if (!function_exists('trText')) {
    // translated plain text, for places that aren't html or escape it themselves
    function trText($message, $values = null, $context = null)
    {
        return Translations::Text($message, $values, $context);
    }
}
