<?php

namespace Tirian\Frontend;

use RuntimeException;
use Tirian\Utils\Utils;

// how harmony starts vite for a site
class Vite
{
    static function Dir()
    {
        return Utils::GetRootPath() . "/frontend";
    }

    // sites without their own vite.config.js use the one shipped in the tirian npm package
    static function Command($sub = "")
    {
        $command = "npx vite";
        if ($sub != "") {
            $command .= " " . $sub;
        }
        if (!file_exists(self::Dir() . "/vite.config.js")) {
            $command .= " --config node_modules/tirian/vite.config.js";
        }
        return $command;
    }

    static function Check()
    {
        if (!is_dir(self::Dir())) {
            throw new RuntimeException("No frontend folder at " . self::Dir());
        }
        if (!is_dir(self::Dir() . "/node_modules")) {
            throw new RuntimeException("Frontend dependencies are missing, run npm install in " . self::Dir());
        }
    }
}
