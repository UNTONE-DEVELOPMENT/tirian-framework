<?php

namespace Tirian\Plugins\Translations\Tasks\Tirian;

use Tirian\Plugins\Translations\Catalogs;
use Tirian\Task;

class UpdateTranslations extends Task
{
    public $frequency = 3600;
    public $onDeploy = true;

    function Run()
    {
        $this->Log(Catalogs::Pull());
        foreach (Catalogs::Compile() as $catalog => $count) {
            $this->Log("$catalog: $count messages");
        }
    }
}
