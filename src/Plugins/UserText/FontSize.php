<?php

namespace Tirian\Plugins\UserText;

use HTMLPurifier_AttrDef;

// every size becomes px and stops at 48. sizes like 2em would add up when they're inside each other
class FontSize extends HTMLPurifier_AttrDef
{
    const MAX = 48;
    // how many px one of each is
    const UNITS = ["px" => 1, "pt" => 4 / 3, "em" => 16, "rem" => 16, "%" => 0.16];
    const NAMES = ["xx-small", "x-small", "small", "medium", "large", "x-large", "xx-large", "smaller"];

    public function validate($string, $config, $context)
    {
        $size = strtolower(trim($string));
        if (in_array($size, self::NAMES)) {
            return $size;
        }
        if (!preg_match('/^(\d{0,6}(?:\.\d{1,6})?)(px|pt|em|rem|%)$/', $size, $match) || $match[1] === "") {
            return false;
        }

        $px = (float)$match[1] * self::UNITS[$match[2]];
        return round(min($px, self::MAX), 2) . "px";
    }
}
