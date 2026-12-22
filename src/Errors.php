<?php

namespace Tirian;

use ErrorException;
use Throwable;
use Tirian\API\Response;
use WeakMap;

// everything that broke a page, an api call or a task is reported here
// reporting does nothing until something listens, which is what the ErrorCollector plugin does
class Errors
{
    const FATAL = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];

    private static $listener = null;
    private static $seen = null;

    // gets the error, its kind (php or task) and where it came from
    static function Listen($callable)
    {
        self::$listener = $callable;
        self::$seen = new WeakMap();
    }

    // never throws, the error being reported matters more
    static function Report($e, $kind = "php", $where = "")
    {
        if (self::$listener === null || $e instanceof ViewStop) {
            return;
        }
        // the same one can pass through a few handlers
        if (isset(self::$seen[$e])) {
            return;
        }
        self::$seen[$e] = true;

        try {
            call_user_func(self::$listener, $e, $kind, $where);
        } catch (Throwable $problem) {
            error_log("Tirian: could not report an error: " . $problem->getMessage());
        }
    }

    // out of memory, timeouts and the like, no handler gets those
    static function Shutdown()
    {
        $error = error_get_last();
        if ($error === null || !in_array($error["type"], self::FATAL)) {
            return;
        }
        // there may be nothing left to report with
        ini_set("memory_limit", "-1");
        $e = new ErrorException($error["message"], 0, $error["type"], $error["file"], $error["line"]);
        self::Report($e);

        if (PHP_SAPI != "cli" && Routing::IsApi() && Response::HasAlerts()) {
            self::Answer($e);
        }
    }

    // php only leaves an empty or half finished answer behind
    private static function Answer($e)
    {
        if (headers_sent()) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);
        header("Cache-Control: no-store");
        echo Response::BackendError($e)->ReturnJson();
    }
}
