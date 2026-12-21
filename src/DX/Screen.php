<?php

namespace Tirian\DX;

use Throwable;
use Tirian\Config\FrameworkConfig;
use Tirian\Config\Project;
use Tirian\Frontend\View;
use Tirian\Utils\Utils;

// what an uncaught error turns into: the dx screen in dev, a plain 500 in prod
class Screen
{
    static function Render(Throwable $e)
    {
        if (self::ShowDetails()) {
            return self::Details($e);
        }
        return self::Generic();
    }

    // dev, or a fresh clone with no .env opened from localhost
    static function ShowDetails()
    {
        if (FrameworkConfig::IsDev()) {
            return true;
        }

        try {
            $hasEnv = file_exists(Project::Root() . "/.env");
        } catch (Throwable $e) {
            $hasEnv = false;
        }
        if ($hasEnv) {
            return false;
        }

        $address = $_SERVER['REMOTE_ADDR'] ?? "";
        return $address == "127.0.0.1" || $address == "::1";
    }

    private static function Details(Throwable $e)
    {
        $title = $e->getMessage();
        $hint = "";
        $items = [];
        $eyebrow = "uh oh";

        if ($e instanceof Problem) {
            $hint = $e->hint;
            $items = $e->items;
        } else {
            $eyebrow = get_class($e);
        }

        $location = $e->getFile() . ":" . $e->getLine();
        $trace = $e->getTraceAsString();
        $logo = file_get_contents(Utils::GetFrameworkPath() . "/Defaults/tirian-icon-white.svg");

        ob_start();
        include Utils::GetFrameworkPath() . "/Defaults/dx.php";
        return ob_get_clean();
    }

    // the site's *500 view if it has one, unless that's what broke
    private static function Generic()
    {
        try {
            return View::Status(500);
        } catch (Throwable $e) {
            error_log("Tirian: 500 page failed too: " . $e->getMessage());
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        ob_start();
        include Utils::GetFrameworkPath() . "/Defaults/error.php";
        return ob_get_clean();
    }
}
