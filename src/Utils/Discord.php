<?php

namespace Tirian\Utils;

// one off messages from php, services use Discord from tirian-services
class Discord
{
    // true when discord took it
    static function Send($webhook, $title, $text, $color)
    {
        $data = [
            "embeds" => [["title" => $title, "description" => $text, "color" => $color]],
            "allowed_mentions" => ["parse" => []],
        ];

        $curl = curl_init($webhook);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);
        curl_setopt($curl, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
        curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        return $status >= 200 && $status < 300;
    }
}
