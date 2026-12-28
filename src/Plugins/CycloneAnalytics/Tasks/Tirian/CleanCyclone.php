<?php

namespace Tirian\Plugins\CycloneAnalytics\Tasks\Tirian;

use Tirian\Config\FrameworkConfig;
use Tirian\Plugins\CycloneAnalytics\DataControllers\TirianCyclone;
use Tirian\Task;

class CleanCyclone extends Task
{
    public $frequency = 86400;

    function Run()
    {
        $days = (int)FrameworkConfig::Get("CYCLONE_KEEP_DAYS");
        if ($days <= 0) {
            return;
        }
        TirianCyclone::DeleteBefore(time() - $days * 86400);
        $this->Log("Removed requests older than $days days");
    }
}
