<?php

namespace Tirian;

use RuntimeException;
use Tirian\Debug\Timings;
use Tirian\DX\Problem;
use Tirian\Registries\Services as Registry;
use Tirian\Utils\Utils;

// talks to the site's services, each one listens on storage/services/<Name>.sock
class Services
{
    // doesn't wait until the service is done with it, false when it couldn't be delivered
    static function Send($service, $message, $data = [])
    {
        return self::Request($service, "send", $message, $data, 5) !== null;
    }

    // waits for what the handler returns, null when that didn't work
    static function Ask($service, $message, $data = [], $timeout = 10)
    {
        $answer = self::Request($service, "ask", $message, $data, $timeout);
        if ($answer === null) {
            return null;
        }
        return $answer["content"];
    }

    // a service that's down is reported, but never breaks the page
    private static function Request($service, $type, $message, $data, $timeout)
    {
        if (!Registry::Has($service)) {
            throw new Problem("There's no service called $service", "Services are folders in <code>site/Services</code>, and the name has to match exactly.", array_keys(Registry::GetAll()));
        }

        $timing = new Timings("service");
        $timing->SetDescription(e($service . ": " . $message));

        $curl = curl_init("http://localhost/" . $type . "/" . rawurlencode($message));
        curl_setopt($curl, CURLOPT_UNIX_SOCKET_PATH, Utils::GetStoragePath() . "/services/" . $service . ".sock");
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($curl, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
        $body = curl_exec($curl);
        $timing->Finish();

        if ($body === false) {
            $reason = curl_error($curl);
            // curl calls the socket localhost port 80
            if (curl_errno($curl) == CURLE_COULDNT_CONNECT) {
                $reason = "it isn't running";
            }
            self::Failed($service, $message, $reason);
            return null;
        }
        $answer = json_decode($body, true);
        if (!is_array($answer)) {
            self::Failed($service, $message, "it didn't answer with json");
            return null;
        }
        // the service has reported this one itself
        if ($answer["error"] !== null) {
            return null;
        }
        return $answer;
    }

    private static function Failed($service, $message, $reason)
    {
        $error = "Could not send $message to the $service service: $reason";
        error_log($error);
        Errors::Report(new RuntimeException($error));
    }
}
