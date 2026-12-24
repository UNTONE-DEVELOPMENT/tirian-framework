<?php

namespace Tirian\Plugins\WeblateConnector\Tasks\Tirian;

use Tirian\Plugins\WeblateConnector\Units;
use Tirian\Task;

// weblate's strings, for the translate page
class UpdateWeblateUnits extends Task
{
    public $frequency = 3600;

    function Run()
    {
        $this->Log("synced " . Units::Sync() . " weblate units");
    }
}
