<?php

namespace Tirian;

use RuntimeException;
use Tirian\Config\FrameworkConfigProvider;

class Plugin
{
    // used in tirian.json under plugins.<name>, defaults to the lowercase class name
    public static $name = "";
    // prefix of the env keys this plugin may define, defaults to the upper case name
    public static $prefix = "";
    // class => instance
    public static $enabled = [];

    protected $options = [];

    function __construct($options = [])
    {
        $this->options = $options;
    }

    static function Name()
    {
        if (static::$name != "") {
            return static::$name;
        }
        return strtolower(self::ShortName());
    }

    static function Prefix()
    {
        if (static::$prefix != "") {
            return static::$prefix;
        }
        return strtoupper(static::Name());
    }

    static function ShortName()
    {
        $parts = explode("\\", static::class);
        return $parts[count($parts) - 1];
    }

    static function IsEnabled()
    {
        return isset(self::$enabled[static::class]);
    }

    // plugin apis call this first, so a disabled plugin fails loudly
    static function Instance()
    {
        if (!isset(self::$enabled[static::class])) {
            throw new RuntimeException(static::ShortName() . " plugin not enabled, call \$app->Enable(" . static::ShortName() . "::class) in boot");
        }
        return self::$enabled[static::class];
    }

    function Options()
    {
        return $this->options;
    }

    function Option($name, $default = null)
    {
        if (array_key_exists($name, $this->options)) {
            return $this->options[$name];
        }
        return $default;
    }

    // global registration: Add() to registries, define config keys
    function Register()
    {
    }

    // runs on every web request before routing, keep it cheap and lazy
    function OnRequest()
    {
    }

    // runs on every harmony cron, so about once a minute, before any task
    function OnCron()
    {
    }

    protected function Add($registry, $key, $value)
    {
        $registry::Add($key, $value);
    }

    protected function AddRoot($registry, $path, $namespace = null)
    {
        $registry::AddPluginRoot($path, $namespace);
    }

    protected function Key($name, $type = "string", $required = false, $default = null, $aliases = [], $source = "env")
    {
        FrameworkConfigProvider::Instance()->PluginKey(static::Name(), static::Prefix(), $name, $type, $required, $default, $aliases, $source);
    }
}
