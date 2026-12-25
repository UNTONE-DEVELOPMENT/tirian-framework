<?php

namespace Tirian\Plugins\UserText;

use HTMLPurifier_AttrTransform;
use Tirian\Config\FrameworkConfig;

// images from other sites are fine. our own addresses aren't, that would open one of our pages for everyone who looks at it
class ImageSource extends HTMLPurifier_AttrTransform
{
    public function transform($attr, $config, $context)
    {
        $host = parse_url($attr["src"] ?? "", PHP_URL_HOST);
        $own = parse_url(FrameworkConfig::Get("URL") ?? "", PHP_URL_HOST);
        if (!is_string($host) || rtrim(strtolower($host), ".") === strtolower((string)$own)) {
            $attr["src"] = "";
            return $attr;
        }
        // the other site doesn't get to know which page it was on
        $attr["referrerpolicy"] = "no-referrer";
        $attr["loading"] = "lazy";
        return $attr;
    }
}
