<?php

namespace Tirian;

use Exception;
use Tirian\API\Response;
use Tirian\Plugins\PageRouter\PageRouter;

// thrown to end a request early, caught by View::Render and friends
class ViewStop extends Exception
{
    public $status = 200;
    public $redirect = null;
    public $body = null;
    public $headers = [];

    function __construct($status = 200, $redirect = null, $body = null, $headers = [])
    {
        parent::__construct("ViewStop " . $status);
        $this->status = $status;
        $this->redirect = $redirect;
        $this->body = $body;
        $this->headers = $headers;
    }

    // json for api routes, plain text for pages
    // $alert is what the frontend's request helper should do about it, see Response::Alert
    static function Message($status, $message, $headers = [], $alert = null)
    {
        if (Routing::IsApi()) {
            $response = new Response(false, $message);
            $response->alert = $alert;
            $headers["Content-Type"] = "application/json";
            return new ViewStop($status, null, $response->ReturnJson(), $headers);
        }
        $headers["Content-Type"] = "text/plain; charset=utf-8";
        return new ViewStop($status, null, $message, $headers);
    }

    // sets status and headers, returns the body to echo
    function Send()
    {
        if ($this->redirect !== null && PageRouter::IsPartial()) {
            return PageRouter::RedirectTo($this->redirect);
        }

        if (!headers_sent()) {
            http_response_code($this->status);
            if ($this->status >= 400) {
                header("Cache-Control: no-store");
            }
            foreach ($this->headers as $name => $value) {
                header($name . ": " . $value);
            }
            if ($this->redirect !== null) {
                header("Location: " . $this->redirect);
            }
        }
        if ($this->body === null) {
            return "";
        }
        return $this->body;
    }
}
