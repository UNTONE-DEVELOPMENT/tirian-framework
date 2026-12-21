<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

// database views, not page views
class DbViews extends FileRegistry
{
    protected static function DefaultRoots()
    {
        return [[Utils::GetDatabasePath() . "/Views", "Site\\Database\\Views"]];
    }
}
