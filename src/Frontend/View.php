<?php

namespace Tirian\Frontend;

use Closure;
use RuntimeException;
use Tirian\API\Response;
use Tirian\Debug\DebugPanel;
use Tirian\Debug\Timings;
use Tirian\Internals\RouteBlock;
use Tirian\Plugins\ErrorCollector\ErrorCollector;
use Tirian\Plugins\Session\Session;
use Tirian\Registries\Layouts;
use Tirian\Registries\Partials;
use Tirian\Registries\Views;
use Tirian\Routing;
use Tirian\Utils\Utils;
use Tirian\ViewStop;

class View
{
    static $currentContent = "";
    // route name of the running view: "index", "foo.bar", "example.{id}"
    static $name = "";
    static $layout = null;

    static function Render($file, $block = null)
    {
        $level = ob_get_level();
        $timing = new Timings("view " . self::$name);
        self::$layout = null;
        self::$currentContent = "";

        try {
            if ($block !== null) {
                $block->Run();
            }
            $content = self::Page($file, $block);
        } catch (ViewStop $stop) {
            self::CleanBuffers($level);
            $timing->Finish();
            return $stop->Send();
        }

        $timing->Finish();
        return DebugPanel::Inject($content);
    }

    private static function Page($file, $block)
    {
        ob_start();
        $result = self::IncludeFile($file);
        $content = ob_get_clean();

        if ($block !== null && $block->header != "") {
            if (str_starts_with($content, $block->header)) {
                $content = substr($content, strlen($block->header));
            }
        }

        if (is_int($result) && $result >= 400 && $result <= 599) {
            return self::StatusPage($result);
        }

        self::$currentContent = $content;
        return self::ApplyLayouts();
    }

    private static function ApplyLayouts()
    {
        $depth = 0;
        while (self::$layout !== null) {
            $name = self::$layout;
            self::$layout = null;

            $depth++;
            if ($depth > 10) {
                throw new RuntimeException("Layouts are nested more than 10 deep, is layout '$name' loading itself?");
            }
            if (!Layouts::Has($name)) {
                throw new RuntimeException("Layout '$name' not found, expected site/Routes/Layouts/$name.php");
            }

            $timing = new Timings("layout " . $name);
            ob_start();
            self::IncludeFile(Layouts::Get($name));
            self::$currentContent = ob_get_clean();
            $timing->Finish();
        }
        return self::$currentContent;
    }

    // keeps view variables out of the include scope
    private static function IncludeFile($__file)
    {
        return include $__file;
    }

    private static function CleanBuffers($level)
    {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }

    // renders *404.php (or whatever code) with that status
    static function Status($code)
    {
        return DebugPanel::Inject(self::StatusPage($code));
    }

    private static function StatusPage($code)
    {
        if (!headers_sent()) {
            http_response_code($code);
            header("Cache-Control: no-store");
        }
        self::$layout = null;
        self::$currentContent = "";

        if (Routing::IsApi()) {
            if (!headers_sent()) {
                header("Content-Type: application/json");
            }
            $response = new Response(false, self::StatusMessage($code));
            return $response->ReturnJson();
        }

        $key = "/*" . $code;
        $file = Utils::GetFrameworkPath() . "/Defaults/error.php";
        if (Views::Has($key)) {
            $file = Views::Get($key);
        }

        ob_start();
        self::IncludeFile($file);
        self::$currentContent = ob_get_clean();
        return self::ApplyLayouts();
    }

    static function StatusMessage($code)
    {
        if ($code == 404) {
            return "not_found";
        }
        if ($code == 403) {
            return "no_permission";
        }
        return strtolower(str_replace(" ", "_", self::StatusText($code)));
    }

    static function StatusText($code)
    {
        $texts = [
            400 => "Bad Request",
            401 => "Unauthorized",
            403 => "Forbidden",
            404 => "Not Found",
            405 => "Method Not Allowed",
            410 => "Gone",
            429 => "Too Many Requests",
            500 => "Internal Server Error",
            503 => "Service Unavailable",
        ];
        if (isset($texts[$code])) {
            return $texts[$code];
        }
        return "Error";
    }

    static function Layout($name)
    {
        self::$layout = $name;
    }

    // draws a partial, named arguments go to the function its file returns
    static function Partial($__name, ...$args)
    {
        if (!Partials::Has($__name)) {
            throw new RuntimeException("Partial '$__name' not found, expected site/Routes/Partials/$__name.php");
        }

        $partial = self::IncludeFile(Partials::Get($__name));
        if (!($partial instanceof Closure)) {
            throw new RuntimeException("Partial '$__name' has to return a function");
        }
        return $partial(...$args);
    }

    static function Redirect($url, $code = 302)
    {
        throw new ViewStop($code, $url);
    }

    static function EmbedTags()
    {
        if (ErrorCollector::IsEnabled()) {
            echo ErrorCollector::ScriptTag();
        }
        echo Embed::Tags();

        // tirian/requests picks this up and sends it as X-CSRF-Token
        $token = Session::MetaToken();
        if ($token != "") {
            echo '<meta name="csrf-token" content="' . e($token) . '">' . "\n";
        }
    }

    // mounted by tirian/react or tirian/svelte, D2.Island is the js side
    static function Island($type, $name, $props = [], $className = "")
    {
        if (!preg_match('/^[a-z]+$/', $type)) {
            throw new RuntimeException("Island type must be lowercase letters, got $type");
        }

        $class = "";
        if ($className != "") {
            $class = ' class="' . e($className) . '"';
        }
        $tag = $type . "-island";
        echo '<' . $tag . ' island="' . e($name) . '"' . $class . '><script type="application/json">' . json_encode($props, JSON_HEX_TAG) . '</script></' . $tag . '>';
    }

    static function ReactIsland($name, $props = [], $className = "")
    {
        self::Island("react", $name, $props, $className);
    }

    static function SvelteIsland($name, $props = [], $className = "")
    {
        self::Island("svelte", $name, $props, $className);
    }

    // outputs the bundle tags for a view, the current view when no name is given
    static function Asset($name = null)
    {
        if ($name === null) {
            $name = self::$name;
        }
        echo Assets::Tags($name);
    }
}
