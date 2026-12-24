<?php

namespace Tirian\Config;

use RuntimeException;

class FrameworkConfigProvider extends ConfigProvider
{
    function Define()
    {
        $this->Key("URL", "string", default: "");
        $this->Key("DEV", "bool", default: false);

        $this->Key("DB_HOST", "string", default: "", aliases: ["DATABASE_HOSTNAME"]);
        $this->Key("DB_USER", "string", default: "", aliases: ["DATABASE_USERNAME"]);
        $this->Key("DB_PASS", "string", default: "", aliases: ["DATABASE_PASSWORD"]);
        $this->Key("DB_NAME", "string", default: "", aliases: ["DATABASE_NAME"]);

        // harmony test, all optional
        $this->Key("TEST_URL", "string", default: "");
        $this->Key("TEST_DB_NAME", "string", default: "");
        $this->Key("TEST_BROWSER", "string", default: "");
        $this->Key("TEST_USERS", "list", default: []);
        $this->Key("TEST_EMPTY", "list", default: []);
        $this->Key("TEST_BEFORE_TAG", "bool", default: false);
    }

    // plugins define keys through here, env keys need the plugin prefix
    function PluginKey($plugin, $prefix, $name, $type = "string", $required = false, $default = null, $aliases = [], $source = "env")
    {
        if ($source == "env" && !str_starts_with($name, $prefix . "_")) {
            throw new RuntimeException("Plugin $plugin can only define env keys starting with {$prefix}_ (got $name)");
        }
        $this->Key($name, $type, $required, $default, $aliases, $source, $plugin);
    }

    protected function Claim($name, $aliases)
    {
        $app = AppConfigProvider::$current;
        if ($app === null) {
            return;
        }
        foreach (array_merge([$name], $aliases) as $candidate) {
            if ($app->Knows($candidate)) {
                throw new RuntimeException("Framework config key $candidate is already used by AppConfig");
            }
        }
    }
}
