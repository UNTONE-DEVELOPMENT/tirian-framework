<?php

namespace Tirian\Plugins\ErrorCollector\DataControllers;

use Tirian\API\API;
use Tirian\API\DataController;
use Tirian\API\Response;
use Tirian\Database\Connection;
use Tirian\Plugins\ErrorCollector\ErrorCollector;
use Tirian\Plugins\Session\RouteExtensions\SameOrigin;

// /api/js_error, anyone can call this so nothing in it is trusted
class JSError extends DataController
{
    #[API(method: 'POST', path: '', route: ['rateLimit' => [20, 60]])]
    function Report()
    {
        $sameOrigin = new SameOrigin();
        $sameOrigin->Before([]);

        $message = $this->Text("message", 1000);
        if ($message == "") {
            return new Response(false, "no_message");
        }

        $record = array_merge(ErrorCollector::RequestInfo(), [
            "kind" => "js",
            "type" => $this->Text("type", 100),
            "message" => $message,
            "trace" => $this->Text("stack", 8000),
            "source" => $this->Text("source", 500),
            "url" => $this->Text("path", 500),
            "method" => "",
        ]);
        ErrorCollector::Queue($record);
        return new Response(true);
    }

    // in here because TirianAdminErrors is only there with the Admin plugin on
    // the error itself stays, it can still need fixing
    static function ScrubUser($userId)
    {
        Connection::execOperation("UPDATE Tirian_Error_Events SET User_ID = NULL, User_Agent = '' WHERE User_ID = ?", "s", [(string)$userId]);
    }

    private function Text($name, $limit)
    {
        $value = $_POST[$name] ?? "";
        if (!is_string($value)) {
            return "";
        }
        return mb_substr(mb_scrub($value, "UTF-8"), 0, $limit, "UTF-8");
    }
}
