<?php

namespace Tirian\Data;

use RuntimeException;

// owns the queries for its tables, they live in site/DataControllers and what uses them is in site/Routes/Api
// a class only has the ones it needs, but they always have these names and always return a Response
// add a static function ScrubUser($userId) when any of it belongs to a user, harmony user:scrub calls them all
abstract class DataController
{
    static function Get($id)
    {
        self::Missing(__FUNCTION__);
    }

    // id => row, the ones that aren't there are left out
    static function GetMany($ids)
    {
        self::Missing(__FUNCTION__);
    }

    static function GetAll()
    {
        self::Missing(__FUNCTION__);
    }

    // the ones that belong to something, like a user's timeline
    static function GetFor($id)
    {
        self::Missing(__FUNCTION__);
    }

    static function Create($data)
    {
        self::Missing(__FUNCTION__);
    }

    static function Edit($id, $data)
    {
        self::Missing(__FUNCTION__);
    }

    static function Delete($id)
    {
        self::Missing(__FUNCTION__);
    }

    // still in the database, but the Get ones act like it's gone
    static function SoftDelete($id)
    {
        self::Missing(__FUNCTION__);
    }

    private static function Missing($method)
    {
        throw new RuntimeException(static::class . " has no " . $method);
    }
}
