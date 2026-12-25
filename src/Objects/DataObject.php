<?php

namespace Tirian\Objects;

// something that looks the same everywhere it's sent, like a user or a post. they live in site/Objects
abstract class DataObject
{
    // the database view is OBJ_ plus this, the class name when it's empty
    public static $view = "";
    // ids in here that are objects too, like ["Creator_ID" => User::class]
    public static $objects = [];

    // the query behind the view, it needs an ID. everything in it can end up in the browser
    abstract function Select();

    // for json columns, pictures and other things sql can't do. gets all of them at once, so one query is enough
    static function Normalise($rows)
    {
        return $rows;
    }

    // the @obj the js side goes by
    static function Name()
    {
        $parts = explode("\\", static::class);
        return $parts[count($parts) - 1];
    }

    static function ViewName()
    {
        if (static::$view != "") {
            return "OBJ_" . static::$view;
        }
        return "OBJ_" . static::Name();
    }

    // null when it isn't there
    static function Get($id)
    {
        return static::GetMany([$id])[$id] ?? null;
    }

    // id => object, the ones that aren't there are left out
    static function GetMany($ids)
    {
        return Objects::Load(static::class, $ids);
    }
}
