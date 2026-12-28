<?php

namespace Tirian\Plugins\CycloneAnalytics;

use Tirian\Plugins\Session\Session;

// the site can extend this to say more about requests
// all of it runs after the response was sent, so no cookies or headers in here
class CycloneProvider
{
    // null for nobody
    function UserID()
    {
        if (!Session::IsEnabled()) {
            return null;
        }
        return Session::UserID();
    }

    // name => value, saved with every request like CycloneAnalytics::Set
    function Extra()
    {
        return [];
    }

    // id => name, for the admin
    function UserNames($ids)
    {
        return [];
    }
}
