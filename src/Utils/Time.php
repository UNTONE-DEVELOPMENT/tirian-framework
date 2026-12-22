<?php

namespace Tirian\Utils;

use DateTime;

class Time
{
    // "3 hours ago" for anything DateTime can read
    static function Ago($date)
    {
        $diff = (new DateTime())->diff(new DateTime($date));

        $units = [
            "year" => $diff->y,
            "month" => $diff->m,
            "week" => intdiv($diff->d, 7),
            "day" => $diff->d % 7,
            "hour" => $diff->h,
            "minute" => $diff->i,
            "second" => $diff->s,
        ];
        foreach ($units as $name => $amount) {
            if ($amount == 0) {
                continue;
            }
            if ($amount > 1) {
                $name .= "s";
            }
            return $amount . " " . $name . " ago";
        }
        return "just now";
    }
}
