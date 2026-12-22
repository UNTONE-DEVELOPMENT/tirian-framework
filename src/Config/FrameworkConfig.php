<?php

namespace Tirian\Config;

class FrameworkConfig
{
    static function Get($name)
    {
        return FrameworkConfigProvider::Get($name);
    }

    static function Has($name)
    {
        return FrameworkConfigProvider::Has($name);
    }

    static function Skip($what, $names)
    {
        return FrameworkConfigProvider::Skip($what, $names);
    }

    static function IsDev()
    {
        try {
            return FrameworkConfigProvider::Get("DEV");
        } catch (\Throwable $e) {
            return false;
        }
    }

    static function Warnings()
    {
        return array_values(ConfigProvider::$warnings);
    }

    // required .env keys that aren't set, from the framework and the app provider
    static function Missing()
    {
        $missing = FrameworkConfigProvider::Instance()->Missing();
        if (AppConfigProvider::$current !== null) {
            $missing = array_merge($missing, AppConfigProvider::$current->Missing());
        }
        return $missing;
    }

    // problems from the framework and the app provider
    static function Validate()
    {
        $problems = FrameworkConfigProvider::Instance()->Validate();
        if (AppConfigProvider::$current !== null) {
            $problems = array_merge($problems, AppConfigProvider::$current->Validate());
        }
        return $problems;
    }
}
