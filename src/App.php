<?php

namespace Tirian;

use RuntimeException;
use Throwable;
use Tirian\API\Response;
use Tirian\Config\AppConfigProvider;
use Tirian\Config\Environment;
use Tirian\Config\FrameworkConfig;
use Tirian\Config\FrameworkConfigProvider;
use Tirian\Config\Project;
use Tirian\Database\Connection;
use Tirian\Debug\Timings;
use Tirian\DX\Problem;
use Tirian\DX\Screen;
use Tirian\Frontend\Content;
use Tirian\Harmony\Harmony;
use Tirian\Utils\Utils;

class App
{
    static $current = null;
    // when the visitor got the response, only set when something was waiting for that
    public static $finishedAt = null;

    private static $afterResponse = [];

    private $problems = [];

    function __construct()
    {
        self::$current = $this;
        set_exception_handler([self::class, "Fail"]);
        register_shutdown_function([Errors::class, "Shutdown"]);
        // shutdown functions, so crashed requests get there too
        if (PHP_SAPI != "cli") {
            register_shutdown_function([self::class, "RunAfterResponse"]);
        }

        // set first so error pages get it too, also replaces php's own version header
        if (PHP_SAPI != "cli") {
            header("X-Powered-By: Tirian (https://tirian.cc)");
            // pages can send their own or take these out with header_remove
            header("X-Content-Type-Options: nosniff");
            header("X-Frame-Options: SAMEORIGIN");
            header("Referrer-Policy: strict-origin-when-cross-origin");
        }

        $root = Project::Root();
        Project::Data();
        Environment::Load($root);
        FrameworkConfigProvider::Instance();
        $this->LoadAppConfig();

        if (FrameworkConfig::IsDev()) {
            Timings::Enable();
            // everything up to here: composer, .env and config
            $timing = new Timings("boot");
            $timing->startTime = $_SERVER["REQUEST_TIME_FLOAT"];
            $timing->Finish();
        }

        $this->problems = FrameworkConfig::Validate();
        if (PHP_SAPI != "cli") {
            $this->CheckConfig();
        } else {
            $this->SwitchFramework();
        }
    }

    // these run before boot.php enables anything, it can use a plugin the installed framework doesn't have yet
    private function SwitchFramework()
    {
        $command = $_SERVER['argv'][1] ?? "";
        if (in_array($command, ["framework:link", "framework:unlink", "framework:update"], true)) {
            $this->Cli();
            exit(0);
        }
    }

    // site/AppConfig.php is picked up if it exists
    private function LoadAppConfig()
    {
        $file = Utils::GetSitePath() . "/AppConfig.php";
        if (!file_exists($file)) {
            return;
        }

        $class = "Site\\AppConfig";
        if (!class_exists($class)) {
            require_once $file;
        }
        if (!class_exists($class) || !is_subclass_of($class, AppConfigProvider::class)) {
            throw new RuntimeException("site/AppConfig.php must define $class extending Tirian\\Config\\AppConfigProvider");
        }
        $class::Instance();
    }

    private function CheckConfig()
    {
        $problems = FrameworkConfig::Validate();
        if (count($problems) > 0) {
            throw self::ConfigProblem($problems);
        }
    }

    // a missing .env is the usual reason on a fresh clone
    private static function ConfigProblem($problems)
    {
        if (!file_exists(Project::Root() . "/.env")) {
            return new Problem(".env file not found!", "Copy <code>.env.example</code> to <code>.env</code> and fill in the values.", $problems);
        }
        return new Problem("Config is invalid", "Fix these in <code>.env</code>, or <code>tirian.json</code> for json keys. <code>.env.example</code> has the full list.", $problems);
    }

    // plugin options from the call win over tirian.json plugins.<name>
    function Enable($class, $options = [])
    {
        if (!class_exists($class)) {
            $hint = "Check the name in <code>boot.php</code>.";
            if (str_starts_with($class, "Tirian\\")) {
                $hint = "The installed framework might be too old for it, run <code>./harmony framework:update</code>, or <code>./harmony framework:link</code> to use a local one.";
            }
            throw new Problem("Plugin $class doesn't exist", $hint);
        }
        if (!is_subclass_of($class, Plugin::class)) {
            throw new RuntimeException("$class is not a Tirian plugin, it has to extend Tirian\\Plugin");
        }
        if (isset(Plugin::$enabled[$class])) {
            return;
        }

        $name = $class::Name();
        $timing = new Timings("enable " . $name);
        $json = Project::Json("plugins." . $name, []);
        if (!is_array($json)) {
            $json = [];
        }
        $merged = array_merge($json, $options);

        $plugin = new $class($merged);
        Plugin::$enabled[$class] = $plugin;
        FrameworkConfigProvider::Instance()->SetPluginOptions($name, $merged);
        $plugin->Register();
        $timing->Finish();
    }

    // every file in site/Content/$folder becomes a page under $prefix, rendered by $view (a view like *Document)
    function ContentView($folder, $view, $prefix = "/")
    {
        Content::Mount($folder, $view, $prefix);
    }

    function Run()
    {
        $this->CheckConfig();

        if (Maintenance::Check()) {
            return;
        }

        foreach (Plugin::$enabled as $class => $plugin) {
            $timing = new Timings("plugin " . $class::Name());
            $plugin->OnRequest();
            $timing->Finish();
        }

        Routing::Run();
    }

    function Cli()
    {
        $argv = $_SERVER['argv'];
        $argv = array_slice($argv, 1);

        $command = "";
        if (isset($argv[0])) {
            $command = $argv[0];
        }
        $params = array_slice($argv, 1);

        $class = Harmony::Find($command);
        if ($class !== null && !$class::$allowInvalidConfig && count($this->problems) > 0) {
            throw self::ConfigProblem($this->problems);
        }

        $code = Harmony::Run($command, $params);
        if (is_int($code) && $code != 0) {
            exit($code);
        }
    }

    // for work the visitor shouldn't wait for, the php worker stays busy until it's done
    static function AfterResponse($callable)
    {
        self::$afterResponse[] = $callable;
    }

    static function RunAfterResponse()
    {
        if (count(self::$afterResponse) == 0) {
            return;
        }
        self::$finishedAt = microtime(true);
        ignore_user_abort(true);

        if (function_exists("fastcgi_finish_request")) {
            fastcgi_finish_request();
        } else {
            // harmony dev's server has no way to close it first, this is as close as it gets
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            flush();
        }

        Connection::RollbackOpen();

        // they can queue more
        while (count(self::$afterResponse) > 0) {
            $callable = array_shift(self::$afterResponse);
            $level = ob_get_level();
            // returns nothing, so not even an ob_flush gets output to the visitor
            ob_start(function () {
                return "";
            });
            try {
                call_user_func($callable);
            } catch (Throwable $e) {
                error_log("Tirian: after response: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
                Errors::Report($e);
            }
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    // handler for anything uncaught
    static function Fail($e)
    {
        error_log("Tirian: " . get_class($e) . ": " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());

        // typing a command wrong isn't worth collecting, tasks report their own
        if (PHP_SAPI != "cli") {
            Errors::Report($e);
        }

        if (PHP_SAPI == "cli") {
            if ($e instanceof Problem) {
                fwrite(STDERR, $e->Text() . "\n");
            } else {
                fwrite(STDERR, $e->getMessage() . "\n");
            }
            exit(1);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if ($e instanceof ViewStop) {
            echo $e->Send();
            return;
        }

        if (!headers_sent()) {
            http_response_code(500);
            header("Cache-Control: no-store");
        }

        if (Routing::IsApi()) {
            $response = Response::BackendError($e);
            echo $response->ReturnJson();
            return;
        }

        if (!headers_sent()) {
            header("Content-Type: text/html; charset=utf-8");
        }
        echo Screen::Render($e);
    }
}
