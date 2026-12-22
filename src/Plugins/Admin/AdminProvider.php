<?php

namespace Tirian\Plugins\Admin;

// the site extends this to say who gets into /tirian/admin
abstract class AdminProvider
{
    // only true lets the visitor in
    abstract function CanAccess();
}
