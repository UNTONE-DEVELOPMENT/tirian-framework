<?php

namespace Tirian\Plugins\PageRouter;

use Tirian\Debug\DebugPanel;
use Tirian\Frontend\Assets;
use Tirian\Frontend\Embed;
use Tirian\Frontend\PageData;
use Tirian\Frontend\View;
use Tirian\Frontend\Vite;
use Tirian\Permissions;
use Tirian\Plugin;
use Tirian\Plugins\Session\Session;
use Tirian\Plugins\Translations\Translations;
use Tirian\Routing;
use Tirian\ViewStop;

// links swap the page without reloading, everything in the layout around it stays
// the js half is in frontend/src/page-router, it asks for just the page with the X-Tirian-Page header
class PageRouter extends Plugin
{
    const HEADER = "X-Tirian-Page";

    // "page", "reload" or "redirect" when a partial request was answered with that
    public static $answer = null;

    private static $fullReload = false;

    function Register()
    {
        Vite::UsePageRouter();
    }

    function OnRequest()
    {
        // one url has two answers, without this the back button can show the json
        if (!Routing::IsApi()) {
            header("Vary: " . self::HEADER, false);
        }
    }

    // the router is asking, it sends the id of the layout it has on screen
    static function IsPartial()
    {
        if (!self::IsEnabled() || Routing::IsApi()) {
            return false;
        }
        return ($_SERVER['HTTP_X_TIRIAN_PAGE'] ?? "") != "";
    }

    // going to or away from this page loads normally
    static function FullReload()
    {
        self::$fullReload = true;
    }

    // goes in a layout instead of View::$currentContent, this is the part that gets swapped
    // $key is for layouts that don't always look the same, another key means a normal load
    static function Content($className = "", $key = "")
    {
        self::Instance();

        $files = Assets::PageFiles(View::ScriptName());
        $layout = self::LayoutID($key);
        // a script that runs on its own can't be stopped or started again
        $swap = !self::$fullReload && $files["kind"] != "plain";

        if (!self::IsPartial()) {
            View::PageData("tirian-page-router", [
                "layout" => $layout,
                "revision" => Assets::Revision(),
                "swap" => $swap,
            ]);
            echo self::Html(View::$currentContent, $className, $files["scopes"]);
            return;
        }

        if (!$swap || $_SERVER['HTTP_X_TIRIAN_PAGE'] !== $layout) {
            throw self::Stop(["route" => "reload"]);
        }
        View::PageShown();
        // nothing around it is needed, so the layouts stop here
        throw self::Stop([
            "route" => "page",
            "html" => self::Html(DebugPanel::Inject(View::$currentContent), $className, $files["scopes"]),
            "title" => Embed::Title(),
            "script" => $files["script"],
            "css" => $files["css"],
            "revision" => Assets::Revision(),
        ]);
    }

    // for everything that ends without reaching Content()
    static function Reload()
    {
        return self::Stop(["route" => "reload"])->Send();
    }

    // fetch would follow a redirect by itself, but it can't leave the site
    static function RedirectTo($url)
    {
        $stop = self::Stop(["route" => "redirect", "url" => $url]);
        $stop->status = 200;
        $stop->headers["Cache-Control"] = "no-store";
        return $stop->Send();
    }

    private static function Stop($data)
    {
        self::$answer = $data["route"];
        return new ViewStop(http_response_code(), null, PageData::Encode($data), ["Content-Type" => "application/json"]);
    }

    private static function Html($content, $className, $scopes)
    {
        $class = "";
        if ($className != "") {
            $class = ' class="' . e($className) . '"';
        }
        // the css files from Css/Views that count here, tirian/vite scopes them to this
        return "<div" . $class . ' page-scope="' . e(implode(" ", $scopes)) . '">' . $content . "</div>\n";
    }

    // everything that decides what's around the page
    // the csrf token and permissions are in the head, so logging in or out or a new role changes it too
    private static function LayoutID($key)
    {
        $parts = [View::$layoutName, (string)View::$layout, $key, Session::MetaToken(), PageData::Encode(Permissions::ForPage())];
        if (Translations::IsEnabled()) {
            $parts[] = Translations::Locale();
        }
        return substr(hash("sha256", implode("\n", $parts)), 0, 16);
    }
}
