<?php

namespace Tirian\Config;

use Dotenv\Dotenv;

class Environment
{
    static $loaded = false;
    static $fileValues = [];

    static function Load($root)
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        $file = $root . "/.env";
        if (!file_exists($file)) {
            return;
        }

        self::$fileValues = Dotenv::parse(file_get_contents($file));
        Dotenv::createImmutable($root)->safeLoad();
    }

    // keys that are written in the .env file itself
    static function FileValues()
    {
        return self::$fileValues;
    }

    static function Raw($name)
    {
        if (isset($_ENV[$name]) && is_string($_ENV[$name])) {
            return $_ENV[$name];
        }
        if (isset($_SERVER[$name]) && is_string($_SERVER[$name])) {
            return $_SERVER[$name];
        }
        $value = getenv($name);
        if ($value !== false) {
            return $value;
        }
        return null;
    }
}
