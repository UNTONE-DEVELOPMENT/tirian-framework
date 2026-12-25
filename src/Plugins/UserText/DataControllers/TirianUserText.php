<?php

namespace Tirian\Plugins\UserText\DataControllers;

use Tirian\API\API;
use Tirian\API\DataController;
use Tirian\API\Response;
use Tirian\Plugins\UserText\UserText;

// previews in editors, so they're the same as the real thing
class TirianUserText extends DataController
{
    public static $path = "tirian/user-text";

    const MAX_LENGTH = 20000;

    // the editor asks while someone's typing
    #[API(method: 'POST', path: '', route: ['requireLogin', 'sameOrigin', 'csrf', 'rateLimit' => [90, 60]])]
    function Preview()
    {
        $text = $_POST["text"] ?? "";
        if (!is_string($text)) {
            return new Response(false, "not_text");
        }
        if (mb_strlen($text) > self::MAX_LENGTH) {
            return new Response(false, "too_long");
        }
        return new Response(true, "ok", ["Html" => UserText::Render($text)]);
    }
}
