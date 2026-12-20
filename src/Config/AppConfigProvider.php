<?php

namespace Tirian\Config;

use RuntimeException;

abstract class AppConfigProvider extends ConfigProvider
{
    static $current = null;

    function __construct()
    {
        self::$current = $this;
    }

    protected function Claim($name, $aliases)
    {
        $framework = FrameworkConfigProvider::Instance();
        foreach (array_merge([$name], $aliases) as $candidate) {
            if ($framework->Knows($candidate)) {
                throw new RuntimeException("AppConfig cannot define $candidate, it belongs to the framework");
            }
        }
    }
}
