<?php

namespace Tirian\DX;

use RuntimeException;

// a setup problem with a fix, shown on the dx screen in dev
// hint can have html (like <code>), items are plain text
class Problem extends RuntimeException
{
    public $hint = "";
    public $items = [];

    function __construct($title, $hint = "", $items = [], $previous = null)
    {
        parent::__construct($title, 0, $previous);
        $this->hint = $hint;
        $this->items = $items;
    }

    // for harmony and the error log
    function Text()
    {
        $text = $this->getMessage();
        if ($this->hint != "") {
            $text .= "\n" . strip_tags($this->hint);
        }
        foreach ($this->items as $item) {
            $text .= "\n  - " . $item;
        }
        return $text;
    }
}
