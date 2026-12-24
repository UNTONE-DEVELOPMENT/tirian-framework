<?php

namespace Tirian\Harmony;

class HarmonyCommand
{
    // command name, defaults to the lowercase class name
    public static $name = "";
    // heading it's listed under
    public static $group = "Site";
    // arguments after the name, like "<Name>" or "[port]"
    public static $usage = "";
    public static $flags = [];
    public static $description = "";
    // deletes or undoes things, red in the list
    public static $dangerous = false;
    // commands like env:check report config problems themselves
    public static $allowInvalidConfig = false;

    // return an int to set the exit code
    function Run($params)
    {
        echo "Command not set up correctly?";
    }
}
