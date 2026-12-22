<?php

namespace Tirian\Config;

use RuntimeException;

abstract class ConfigProvider
{
    const TYPES = ["string", "int", "bool", "list", "json"];

    static $instances = [];
    static $warnings = [];
    static $skipped = [];

    protected $keys = [];
    protected $pluginOptions = [];

    // sites and plugins call Key() in here
    abstract function Define();

    static function Instance()
    {
        $class = static::class;
        if (!isset(self::$instances[$class])) {
            $instance = new static();
            self::$instances[$class] = $instance;
            $instance->Define();
        }
        return self::$instances[$class];
    }

    static function Get($name)
    {
        return static::Instance()->Value($name);
    }

    static function Has($name)
    {
        return static::Instance()->Knows($name);
    }

    // for things that can drop out when their keys aren't set, like mail or webhooks
    // true (and logged) when any is empty, required ones can only be empty in dev
    static function Skip($what, $names)
    {
        $provider = static::Instance();
        $empty = [];
        foreach ($names as $name) {
            if ($provider->IsEmpty($name)) {
                $empty[] = $name;
            }
        }
        if (count($empty) == 0) {
            return false;
        }

        $message = "skipped " . $what . ", not set: " . implode(", ", $empty);
        if (!isset(self::$skipped[$message])) {
            self::$skipped[$message] = true;
            error_log("Tirian: " . $message);
        }
        return true;
    }

    function Key($name, $type = "string", $required = false, $default = null, $aliases = [], $source = "env", $plugin = null)
    {
        if (!in_array($type, self::TYPES)) {
            throw new RuntimeException("Config key $name has unknown type '$type'");
        }
        if ($source != "env" && $source != "json") {
            throw new RuntimeException("Config key $name has unknown source '$source'");
        }
        if (isset($this->keys[$name])) {
            throw new RuntimeException("Config key $name is defined twice");
        }

        $this->Claim($name, $aliases);

        $this->keys[$name] = [
            "name" => $name,
            "type" => $type,
            "required" => $required,
            "default" => $default,
            "aliases" => $aliases,
            "source" => $source,
            "plugin" => $plugin,
        ];
    }

    // subclasses reject names that belong to someone else
    protected function Claim($name, $aliases)
    {
    }

    function Knows($name)
    {
        if (isset($this->keys[$name])) {
            return true;
        }
        foreach ($this->keys as $key) {
            if (in_array($name, $key["aliases"])) {
                return true;
            }
        }
        return false;
    }

    function Definitions()
    {
        return $this->keys;
    }

    function SetPluginOptions($plugin, $options)
    {
        $this->pluginOptions[$plugin] = $options;
    }

    function Value($name)
    {
        if (!isset($this->keys[$name])) {
            throw new RuntimeException("Unknown config key $name");
        }

        $result = $this->Resolve($this->keys[$name]);
        if ($result["from"] == "missing") {
            throw new RuntimeException("Missing required config key $name" . $this->AliasHint($this->keys[$name]));
        }
        if ($result["from"] == "alias") {
            $this->Warn($result["name"] . " is deprecated, rename it to " . $name);
        }
        return $result["value"];
    }

    private function IsEmpty($name)
    {
        if (in_array($name, $this->Missing()) && FrameworkConfig::IsDev()) {
            return true;
        }
        $value = $this->Value($name);
        return $value === null || $value === "" || $value === [];
    }

    // where a value came from: canonical, alias, default, json or missing
    function Resolve($key)
    {
        $name = $key["name"];

        if ($key["source"] == "json") {
            $value = $this->JsonValue($key);
            if ($value !== null) {
                return ["value" => $this->Cast($key, $value), "from" => "json", "name" => $name];
            }
        } else {
            $names = array_merge([$name], $key["aliases"]);
            foreach ($names as $index => $candidate) {
                $raw = Environment::Raw($candidate);
                if ($raw === null) {
                    continue;
                }
                if ($raw === "" && ($key["type"] != "string" || $key["required"])) {
                    continue;
                }

                $from = "canonical";
                if ($index > 0) {
                    $from = "alias";
                }
                return ["value" => $this->Cast($key, $raw, $candidate), "from" => $from, "name" => $candidate];
            }
        }

        if ($key["required"]) {
            return ["value" => null, "from" => "missing", "name" => $name];
        }
        return ["value" => $key["default"], "from" => "default", "name" => $name];
    }

    protected function JsonValue($key)
    {
        if ($key["plugin"] !== null) {
            $options = $this->pluginOptions[$key["plugin"]] ?? [];
            if (array_key_exists($key["name"], $options)) {
                return $options[$key["name"]];
            }
            return Project::Json("plugins." . $key["plugin"] . "." . $key["name"]);
        }
        return Project::Json($key["name"]);
    }

    protected function Cast($key, $raw, $label = null)
    {
        if ($label === null) {
            $label = $key["name"];
        }
        $type = $key["type"];

        if ($type == "json") {
            if (is_string($raw) && $key["source"] == "env") {
                $decoded = json_decode($raw, true);
                if ($decoded === null && trim($raw) != "null") {
                    throw new RuntimeException("Config key $label must be json: " . json_last_error_msg());
                }
                return $decoded;
            }
            return $raw;
        }

        if ($type == "string") {
            if (is_array($raw)) {
                throw new RuntimeException("Config key $label must be a string");
            }
            return (string)$raw;
        }

        if ($type == "int") {
            if (is_int($raw)) {
                return $raw;
            }
            if (!is_string($raw) || !preg_match('/^-?\d+$/', trim($raw))) {
                throw new RuntimeException("Config key $label must be an int");
            }
            return (int)trim($raw);
        }

        if ($type == "bool") {
            if (is_bool($raw)) {
                return $raw;
            }
            $text = strtolower(trim((string)$raw));
            if ($text == "true" || $text == "1") {
                return true;
            }
            if ($text == "false" || $text == "0") {
                return false;
            }
            throw new RuntimeException("Config key $label must be true, false, 1 or 0");
        }

        // list
        if (is_array($raw)) {
            return $raw;
        }
        if (trim($raw) == "") {
            return [];
        }
        return array_map("trim", explode(",", $raw));
    }

    protected function AliasHint($key)
    {
        if (count($key["aliases"]) == 0) {
            return "";
        }
        return " (also accepted as " . implode(", ", $key["aliases"]) . ")";
    }

    protected function Warn($message)
    {
        if (isset(self::$warnings[$message])) {
            return;
        }
        self::$warnings[$message] = $message;
        error_log("Tirian config: " . $message);
    }

    // required .env keys that aren't set
    function Missing()
    {
        $missing = [];
        foreach ($this->keys as $name => $key) {
            if ($key["source"] != "env" || !$key["required"]) {
                continue;
            }
            try {
                $result = $this->Resolve($key);
            } catch (RuntimeException $e) {
                // set, just not valid
                continue;
            }
            if ($result["from"] == "missing") {
                $missing[] = $name;
            }
        }
        return $missing;
    }

    // returns a list of problems instead of throwing
    // missing .env keys are fine in dev, Value() still throws once something needs one
    function Validate()
    {
        $problems = [];
        $allowed = [];
        if (FrameworkConfig::IsDev()) {
            $allowed = $this->Missing();
        }
        foreach ($this->keys as $name => $key) {
            if (in_array($name, $allowed)) {
                continue;
            }
            try {
                $this->Value($name);
            } catch (RuntimeException $e) {
                $problems[] = $e->getMessage();
            }
        }
        return $problems;
    }
}
