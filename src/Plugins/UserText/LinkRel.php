<?php

namespace Tirian\Plugins\UserText;

use HTMLPurifier_AttrTransform;
use Tirian\Config\FrameworkConfig;

// links to other sites don't get anything from us
class LinkRel extends HTMLPurifier_AttrTransform
{
    public function transform($attr, $config, $context)
    {
        $host = parse_url($attr["href"] ?? "", PHP_URL_HOST);
        if (!is_string($host)) {
            return $attr;
        }
        $own = parse_url(FrameworkConfig::Get("URL") ?? "", PHP_URL_HOST);
        if (strtolower($host) !== strtolower((string)$own)) {
            $attr["rel"] = "nofollow ugc noopener";
        }
        return $attr;
    }
}
