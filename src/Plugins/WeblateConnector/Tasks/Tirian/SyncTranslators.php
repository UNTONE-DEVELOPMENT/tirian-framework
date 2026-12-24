<?php

namespace Tirian\Plugins\WeblateConnector\Tasks\Tirian;

use Tirian\Plugins\WeblateConnector\Translators;
use Tirian\Task;

// translator credits
class SyncTranslators extends Task
{
    public $frequency = 86400;

    function Run()
    {
        $this->Log("synced " . Translators::Sync() . " weblate changes");
    }
}
