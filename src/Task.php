<?php

namespace Tirian;

// tasks live in site/Tasks and extend this
class Task
{
    public $taskName = "";
    // seconds between runs for harmony cron, null only runs when called, under 60 needs cron:fast
    public $frequency = null;
    // also runs at the end of every deploy, after the migrations
    public $onDeploy = false;

    function Run()
    {
    }

    function Log($text)
    {
        $color = $this->Color($this->taskName);
        $tag = "[" . $this->taskName . "]";
        $tag = str_pad($tag, 20, " ", STR_PAD_LEFT);

        echo $color . $tag . "\033[0m " . $text . "\n";
    }

    private function Color($name)
    {
        $code = crc32($name) % 256;
        return "\033[38;5;" . $code . "m";
    }
}
