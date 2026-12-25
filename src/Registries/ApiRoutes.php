<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class ApiRoutes extends FileRegistry
{
    protected static $recursive = true;

    protected static function DefaultRoots()
    {
        return [[Utils::GetRoutesPath() . "/Api", "Site\\Routes\\Api"]];
    }

    protected static function Entry($file, $root)
    {
        if (!self::IsClass($file)) {
            return null;
        }
        return parent::Entry($file, $root);
    }

    // the ones in some other folder, for hosts from Routing::AddHost
    static function In($folder, $namespace)
    {
        return static::Scan([$folder, $namespace]);
    }

    // TODO: goes away with the old api files, those run as soon as they're loaded so this can't use class_exists
    static function IsClass($file)
    {
        return preg_match('/^(final )?class \w+ extends \\\\?([\w\\\\]+\\\\)?ApiRoutes\b/m', file_get_contents($file)) === 1;
    }
}
