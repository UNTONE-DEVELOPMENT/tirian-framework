<?php

namespace Tirian;

class Utils
{
    static function GetRootPath() {
        return realpath($_SERVER['DOCUMENT_ROOT'] . '/../');
    }
    static function GetAppPath() {
        return realpath(self::GetRootPath() . "/app");
    }
}