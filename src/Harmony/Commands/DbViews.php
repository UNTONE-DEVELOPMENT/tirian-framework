<?php

namespace Tirian\Harmony\Commands;

use Tirian\Database\ViewManager;
use Tirian\Harmony\HarmonyCommand;

class DbViews extends HarmonyCommand
{
    public static $name = "db:views";
    public static $group = "Database";
    public static $description = "sync db views from site/Database/Views, site/Objects and database.softDelete";

    function Run($params)
    {
        ViewManager::Sync();
        return 0;
    }
}
