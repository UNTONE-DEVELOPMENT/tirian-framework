<?php

namespace Tirian\Utils;

use Tirian\Debug\Timings;

// one off messages from php, services use Discord from tirian-services
class Discord
{
    // true when discord took it
    static function Send($webhook, $title, $text, $color)
    {
        return self::SendMessage($webhook, ["embeds" => [["title" => $title, "description" => $text, "color" => $color]]]);
    }

    // for more than one embed or another name, $data is what discord's docs have for executing a webhook
    static function SendMessage($webhook, $data)
    {
        $timing = new Timings("discord webhook");
        $data["allowed_mentions"] = ["parse" => []];

        $curl = curl_init($webhook);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);
        curl_setopt($curl, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
        curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $timing->Finish();
        return $status >= 200 && $status < 300;
    }
}
