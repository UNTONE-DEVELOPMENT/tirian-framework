<?php

namespace Tirian\API;

use Throwable;
use Tirian\Config\FrameworkConfig;
use Tirian\Debug\Timings;
use Tirian\DX\Problem;
use Tirian\Errors;

// success is true or false, alert tells the frontend's request helper to deal with it
class Response
{
    public $success = true;
    public $message = "";
    public $content = [];
    public $alert = null;
    // the alert of the response that was sent
    public static $returnedAlert = null;

    private static $withoutAlerts = [];

    public function __construct($success = true, string $message = "", $content = [])
    {
        $this->success = $success;
        $this->message = $message;
        $this->content = $content;
    }

    // the frontend shows a toast for it and stops, or runs what Requests.OnAlert has for it
    public static function Alert(string $alert, string $message = "", $content = [])
    {
        $response = new Response(false, $message, $content);
        $response->alert = $alert;
        return $response;
    }

    // a message the frontend shows to the user, the page carries on
    public static function UserError(string $message, $content = [])
    {
        return self::Alert("message", $message, $content);
    }

    // the user isn't allowed to do this
    public static function Restricted(string $message = "", $content = [])
    {
        return self::Alert("restricted", $message, $content);
    }

    // paths other apps depend on, these and everything under them keep answering like before alerts existed
    // call it before new App(), so it counts for errors in there too
    public static function WithoutAlerts($paths)
    {
        self::$withoutAlerts = array_merge(self::$withoutAlerts, $paths);
    }

    public static function HasAlerts()
    {
        $current = parse_url($_SERVER['REQUEST_URI'] ?? "/", PHP_URL_PATH);
        $current = trim((string)$current, "/") . "/";
        foreach (self::$withoutAlerts as $path) {
            if (str_starts_with($current, trim($path, "/") . "/")) {
                return false;
            }
        }
        return true;
    }

    // unexpected backend error, content has what the frontend error dialog shows
    public static function BackendError(Throwable $e)
    {
        error_log("Tirian backend error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
        Errors::Report($e);

        // details only leave the server in dev
        $content = [
            "errno" => $e->getCode(),
            "errstr" => "see the server log",
            "errfile" => "",
            "errline" => 0,
        ];
        if (FrameworkConfig::IsDev()) {
            $content["errstr"] = $e->getMessage();
            $content["errfile"] = $e->getFile();
            $content["errline"] = $e->getLine();
            $content["trace"] = $e->getTraceAsString();
            if ($e instanceof Problem) {
                $content["hint"] = strip_tags($e->hint);
                $content["items"] = $e->items;
            }
        }
        return self::Alert("system_error", "backend_error", $content);
    }

    // what api files and data controllers return becomes the body
    public static function Output($result)
    {
        if ($result instanceof Response) {
            return $result->ReturnJson();
        }
        if (is_array($result)) {
            $response = new Response(true, "", $result);
            return $response->ReturnJson();
        }
        if ($result === null || is_bool($result)) {
            return "";
        }
        return (string)$result;
    }

    public function Return()
    {
        $data = $this->Status();
        $data["message"] = $this->message;
        $data["content"] = $this->content;
        if (Timings::Enabled()) {
            $data["timings"] = Timings::Export();
        }
        return $data;
    }

    // success and the alert, or the numbers that were there before alerts
    private function Status()
    {
        if ($this->alert === null) {
            return ["success" => $this->success];
        }
        if (self::HasAlerts()) {
            return ["success" => $this->success, "alert" => $this->alert];
        }
        if ($this->alert == "system_error") {
            return ["success" => -1];
        }
        if ($this->alert == "message") {
            return ["success" => -2];
        }
        return ["success" => $this->success];
    }

    public function ReturnJson()
    {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        Timings::FinishAll();
        self::$returnedAlert = $this->alert;

        if (isset($_REQUEST['compress'])) {
            $data = ['_dev' => "Compressed response. Remove 'compress' parameter for human-readable form."];
            $data = array_merge($data, $this->Status());
            $data['message'] = $this->message;
            $data['content'] = $this->_pack($this->content);
            if (Timings::Enabled()) {
                $data['timings'] = Timings::Export();
            }

            if (!headers_sent()) {
                header('Content-Encoding: gzip');
            }
            return gzencode($this->Encode($data), 9);
        }
        return $this->Encode($this->Return());
    }

    private function Encode($data)
    {
        return json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    // lists of rows become { _t, k, d, types } tables
    private function _pack($data)
    {
        if (!is_array($data) || empty($data)) {
            return $data;
        }

        $isList = array_is_list($data);

        if ($isList) {
            // pack each element first
            $data = array_map(fn($row) => is_array($row) ? $this->_pack($row) : $row, $data);

            if (!is_array($data[0])) {
                return $data;
            }

            // collect all keys across all rows
            $keys = [];
            foreach ($data as $row) {
                if (!is_array($row)) {
                    return $data;
                }
                // rows that were packed already can't be packed again
                if (isset($row['_t'])) {
                    return $data;
                }
                foreach (array_keys($row) as $k) {
                    $keys[$k] = true;
                }
            }
            $keys = array_keys($keys);

            return [
                "_t" => true,
                "k" => $keys,
                "d" => array_map(fn($row) => array_map(fn($k) => $row[$k] ?? null, $keys), $data),
                "types" => array_map(fn($k) => gettype($data[0][$k] ?? null), $keys),
            ];
        }

        // associative, go into the values
        foreach ($data as &$val) {
            if (is_array($val)) {
                $val = $this->_pack($val);
            }
        }
        unset($val);
        return $data;
    }
}
