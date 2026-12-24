<?php

namespace Tirian\Plugins\WeblateConnector;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Frontend\Vite;
use Tirian\Plugin;
use Tirian\Plugins\PageRouter\PageRouter;
use Tirian\Plugins\Session\Session;
use Tirian\Plugins\Translations\Languages;
use Tirian\Plugins\Translations\Translations;
use Tirian\Plugins\WeblateConnector\DataControllers\TirianWeblateLinks;
use Tirian\Registries\Api;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Layouts;
use Tirian\Registries\Migrations;
use Tirian\Registries\Tasks;
use Tirian\Registries\Views;
use Tirian\Routing;

// everything that talks to weblate, the Translations plugin only knows about po files
class WeblateConnector extends Plugin
{
    public static $prefix = "WEBLATE";

    const DEFAULT_URL = "https://weblate.untone.uk";
    // set by the translate page, holds the locale being translated
    const TRANSLATE_COOKIE = "translate";
    const WRAPPER = "weblate/wrap.js";
    const BRIDGE_PATH = "/tirian/weblate-bridge.js";

    private static $translateMode = null;
    private $provider = null;

    function Register()
    {
        if (!Translations::IsEnabled()) {
            throw new RuntimeException("WeblateConnector needs the Translations plugin, enable Translations before it");
        }
        $provider = $this->Option("provider", WeblateProvider::class);
        if (!is_string($provider) || !is_a($provider, WeblateProvider::class, true)) {
            throw new RuntimeException("WeblateConnector option 'provider' has to be a class extending Tirian\\Plugins\\WeblateConnector\\WeblateProvider");
        }

        $this->Key("WEBLATE_URL", "string", default: self::DEFAULT_URL);
        $this->Key("WEBLATE_PROJECT", "string", default: $this->Option("project", ""));
        $this->Key("WEBLATE_COMPONENT", "string", default: $this->Option("component", "web"));
        // text from the database lives in its own component, sharing the po repo with the main one
        // (the env key is older than the general name)
        $this->Key("WEBLATE_SOLUTIONS_COMPONENT", "string", default: $this->Option("database_component", "database"));
        $this->Key("WEBLATE_TOKEN", "string", default: "");
        // only ever set on prod, uploads source strings built from the database to weblate
        $this->Key("WEBLATE_PUSH_SOURCES", "bool", default: false);

        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        Migrations::OwnTables([
            "Tirian_Weblate_Units",
            "Tirian_Weblate_Seen",
            "Tirian_Weblate_Links",
            "Tirian_Weblate_Link_Codes",
            "Tirian_Weblate_Contributions",
        ]);
        $this->AddRoot(Views::class, __DIR__ . "/Views");
        $this->AddRoot(Layouts::class, __DIR__ . "/Layouts");
        $this->AddRoot(Api::class, __DIR__ . "/Api");
        $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\WeblateConnector\\DataControllers");
        $this->AddRoot(Tasks::class, __DIR__ . "/Tasks", "Tirian\\Plugins\\WeblateConnector\\Tasks");
        Routing::AddRoute("GET", self::BRIDGE_PATH, [self::class, "ServeBridge"]);
        Vite::AddEntry("tirian-translate", "weblate/translate.js");
        Vite::UseTranslations(self::WRAPPER);

        // only marked pages pay for any of this
        if (self::TranslateMode()) {
            Translations::SetWrapper([self::class, "Mark"], self::WRAPPER);
            Translations::SetLocalePicker(function () {
                return $_COOKIE[self::TRANSLATE_COOKIE];
            });
            // marked pages are only for the translate page, nothing should keep a copy
            // done at the end so the cache route key doesn't win
            header_register_callback(function () {
                header("Cache-Control: private, no-store");
            });
        }
    }

    function OnRequest()
    {
        // the page router's requests don't say they're from the frame, so it loads normally in there
        if (self::TranslateMode() && PageRouter::IsEnabled()) {
            PageRouter::FullReload();
        }
    }

    // translate mode is the site side of the translate page: every message gets wrapped in markers with its id for the overlay.
    // the cookie is shared with normal tabs, so it only counts for pages loaded in an iframe and requests made from them
    static function TranslateMode()
    {
        if (self::$translateMode !== null) {
            return self::$translateMode;
        }
        self::$translateMode = false;

        $locale = $_COOKIE[self::TRANSLATE_COOKIE] ?? null;
        if ($locale === null) {
            return false;
        }
        if ($locale === Translations::SOURCE || $locale === Languages::DEBUG) {
            return false;
        }

        $inFrame = ($_SERVER["HTTP_SEC_FETCH_DEST"] ?? "") === "iframe";
        // tirian/requests sends this from inside translate mode
        $fromFrame = ($_SERVER["HTTP_X_TRANSLATE_MODE"] ?? "") === "1";
        if (!$inFrame && !$fromFrame) {
            return false;
        }

        if (!in_array($locale, array_column(Translations::Languages(), "Code"), true)) {
            return false;
        }
        self::$translateMode = true;
        return true;
    }

    // translate mode markers: \u{E002}id\u{E003}text\u{E004}, private use characters so they survive escaping
    // same as markMessage in weblate/wrap.js
    static function Mark($id, $text)
    {
        return "\u{E002}" . $id . "\u{E003}" . $text . "\u{E004}";
    }

    // without a trailing slash, empty when WEBLATE_URL isn't http or https
    static function Url()
    {
        $url = rtrim(trim((string)FrameworkConfig::Get("WEBLATE_URL")), "/");
        if ($url === "") {
            return self::DEFAULT_URL;
        }
        if (!preg_match('#^https?://[^/]#i', $url)) {
            return "";
        }
        return $url;
    }

    static function DatabaseComponent()
    {
        return (string)FrameworkConfig::Get("WEBLATE_SOLUTIONS_COMPONENT");
    }

    // what the site is called on the translate page and on weblate
    static function SiteName()
    {
        return self::Instance()->Option("name", \Tirian\Frontend\Embed::SiteName());
    }

    static function Provider()
    {
        $plugin = self::Instance();
        if ($plugin->provider === null) {
            $class = $plugin->Option("provider", WeblateProvider::class);
            $plugin->provider = new $class();
        }
        return $plugin->provider;
    }

    // View::EmbedTags prints it on every page, for the js
    static function PageData()
    {
        $username = null;
        if (Session::IsEnabled() && Session::MetaToken() != "") {
            $username = TirianWeblateLinks::Get(Session::UserID());
        }

        $name = self::SiteName();
        $texts = array_merge([
            "show" => "Show on " . $name,
            "linkTitle" => "Link to " . $name,
            "linkText" => "Your translations will be credited to your account on " . $name . ".",
        ], self::Instance()->Option("texts", []));

        return [
            "url" => self::Url(),
            "username" => $username,
            "name" => $name,
            "colour" => self::Instance()->Option("colour", "#3d63c2"),
            "texts" => $texts,
            "translate" => self::TranslateMode(),
            "bridgeVersion" => self::BridgeVersion(),
        ];
    }

    static function TranslatePageData()
    {
        return [
            "weblate" => self::Url(),
            "weblatePath" => "/translate/" . FrameworkConfig::Get("WEBLATE_PROJECT") . "/" . FrameworkConfig::Get("WEBLATE_COMPONENT") . "/",
            "data" => Translate::PageData(),
            // where the file:line a string comes from can be read, like https://github.com/you/site/blob/main/
            "source" => self::Instance()->Option("source"),
        ];
    }

    // the bridge weblate loads, the same file for every site. also works without any plugin on:
    // Routing::AddRoute("GET", WeblateConnector::BRIDGE_PATH, [WeblateConnector::class, "ServeBridge"]);
    static function ServeBridge()
    {
        header("Content-Type: application/javascript; charset=utf-8");
        header("Cache-Control: public, max-age=300");
        readfile(__DIR__ . "/weblate-bridge.js");
    }

    // the version of the copy this site has, to tell when weblate still loads an older one
    static function BridgeVersion()
    {
        preg_match('/const VERSION = (\d+);/', file_get_contents(__DIR__ . "/weblate-bridge.js"), $match);
        return (int)($match[1] ?? 0);
    }
}
