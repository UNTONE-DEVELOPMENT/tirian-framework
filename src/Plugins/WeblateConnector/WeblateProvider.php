<?php

namespace Tirian\Plugins\WeblateConnector;

// what only the site knows. extend it and pass it as the 'provider' option, everything here is optional
class WeblateProvider
{
    // user id => name, leave out the ones without one
    function Names($ids)
    {
        return [];
    }

    // picture url of a user, or null
    function Avatar($id)
    {
        return null;
    }

    // stand-in values for route parameters, for a route like /items/{item}
    // pages translators have actually been on are tried before these
    function Examples($pattern)
    {
        return [];
    }
}
