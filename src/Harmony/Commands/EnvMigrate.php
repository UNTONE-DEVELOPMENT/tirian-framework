<?php

namespace Tirian\Harmony\Commands;

use Tirian\Config\AppConfigProvider;
use Tirian\Config\Environment;
use Tirian\Config\FrameworkConfigProvider;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Utils\Utils;

class EnvMigrate extends HarmonyCommand
{
    public static $name = "env:migrate";
    public static $group = "Config";
    public static $description = "rename aliased keys in .env to their canonical names";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $file = Utils::GetRootPath() . "/.env";
        if (!file_exists($file)) {
            echo "No .env file\n";
            return 1;
        }

        $providers = [FrameworkConfigProvider::Instance()];
        if (AppConfigProvider::$current !== null) {
            $providers[] = AppConfigProvider::$current;
        }

        $present = array_keys(Environment::FileValues());
        $lines = explode("\n", file_get_contents($file));
        $changed = 0;

        foreach ($providers as $provider) {
            foreach ($provider->Definitions() as $name => $key) {
                if (in_array($name, $present)) {
                    continue;
                }
                foreach ($key["aliases"] as $alias) {
                    foreach ($lines as $index => $line) {
                        $pattern = '/^(\s*(?:export\s+)?)' . preg_quote($alias, "/") . '(\s*=)/';
                        if (preg_match($pattern, $line)) {
                            $lines[$index] = preg_replace($pattern, '${1}' . $name . '${2}', $line);
                            echo "$alias -> $name\n";
                            $changed++;
                            $present[] = $name;
                            break;
                        }
                    }
                }
            }
        }

        if ($changed == 0) {
            echo "Nothing to migrate\n";
            return 0;
        }

        file_put_contents($file, implode("\n", $lines));
        echo "Updated .env ($changed keys)\n";
        return 0;
    }
}
