<?php

namespace Tirian;

use Tirian\API\Response;
use Tirian\Registries\Views;
use Tirian\Utils\Utils;

class Maintenance
{
    static $bypass = false;

    static function FlagPath()
    {
        return Utils::GetStoragePath() . "/maintenance";
    }

    // lets this request through even when maintenance is on
    static function Bypass()
    {
        self::$bypass = true;
    }

    static function IsOn()
    {
        return file_exists(self::FlagPath());
    }

    static function Enable($retry = 60)
    {
        $folder = Utils::GetStoragePath();
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        file_put_contents(self::FlagPath(), json_encode(["since" => time(), "retry" => $retry]));
    }

    static function Disable()
    {
        if (file_exists(self::FlagPath())) {
            unlink(self::FlagPath());
        }
    }

    // returns true when it answered the request
    static function Check()
    {
        if (self::$bypass) {
            return false;
        }
        if (!file_exists(self::FlagPath())) {
            return false;
        }

        $retry = 60;
        $flag = json_decode(file_get_contents(self::FlagPath()), true);
        if (is_array($flag) && isset($flag["retry"])) {
            $retry = (int)$flag["retry"];
        }

        http_response_code(503);
        header("Retry-After: " . $retry);
        header("Cache-Control: no-store");

        if (Routing::IsApi()) {
            $response = Response::Alert("maintenance", "maintenance");
            echo $response->ReturnJson();
            return true;
        }

        $file = Utils::GetFrameworkPath() . "/Defaults/maintenance.php";
        if (Views::Has("/*maintenance")) {
            $file = Views::Get("/*maintenance");
        }
        include $file;
        return true;
    }
}
