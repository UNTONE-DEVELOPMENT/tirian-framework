<?php

namespace Tirian\Database;

// a database view in src/Views, created as DYN_<ClassName>
class View
{
    // class names of other views this one selects from
    public $requires = [];

    function Select()
    {
        return "";
    }
}
