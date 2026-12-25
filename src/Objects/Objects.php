<?php

namespace Tirian\Objects;

use RuntimeException;
use Tirian\Database\Connection;

// puts data objects where rows only have their ids
class Objects
{
    // what's being loaded right now, an object can't have itself in it
    private static $loading = [];

    // Fill($rows, ["User_ID" => User::class]) gives every row a User, null when there isn't one
    // User_ID stays and gets a User next to it. a column without _ID is replaced, so Creator is the object
    static function Fill($rows, $objects)
    {
        foreach ($objects as $column => $class) {
            $ids = [];
            foreach ($rows as $row) {
                if (!array_key_exists($column, $row)) {
                    throw new RuntimeException("There's no $column in these rows to make a " . $class::Name() . " from");
                }
                $ids[] = $row[$column];
            }
            $found = self::Load($class, $ids);

            foreach ($rows as $index => $row) {
                $id = $row[$column];
                $object = null;
                if ($id !== null) {
                    $object = $found[$id] ?? null;
                }
                $rows[$index][self::KeyFor($column)] = $object;
            }
        }
        return $rows;
    }

    // the same for a single row
    static function FillOne($row, $objects)
    {
        return self::Fill([$row], $objects)[0];
    }

    // id => object
    static function Load($class, $ids)
    {
        if (!is_subclass_of($class, DataObject::class)) {
            throw new RuntimeException("$class has to extend Tirian\\Objects\\DataObject");
        }

        $wanted = [];
        foreach ($ids as $id) {
            if ($id !== null) {
                $wanted[$id] = $id;
            }
        }
        if (count($wanted) == 0) {
            return [];
        }
        if (in_array($class, self::$loading)) {
            throw new RuntimeException("Data objects have each other in them: " . implode(" > ", self::$loading) . " > $class");
        }

        self::$loading[] = $class;
        try {
            $rows = [];
            foreach (array_chunk(array_values($wanted), 500) as $chunk) {
                $marks = implode(", ", array_fill(0, count($chunk), "?"));
                // numbers as numbers, big ones get rounded as text
                $types = "";
                foreach ($chunk as $id) {
                    if (is_int($id) || ctype_digit($id)) {
                        $types .= "i";
                    } else {
                        $types .= "s";
                    }
                }
                $rows = array_merge($rows, Connection::execSelect(
                    "SELECT * FROM `" . $class::ViewName() . "` WHERE ID IN ($marks)",
                    $types,
                    $chunk
                ));
            }
            if (count($rows) == 0) {
                return [];
            }
            $rows = self::Fill($rows, $class::$objects);
            $rows = $class::Normalise($rows);
        } finally {
            array_pop(self::$loading);
        }

        $objects = [];
        foreach ($rows as $row) {
            $objects[$row["ID"]] = ["@obj" => $class::Name()] + $row;
        }
        return $objects;
    }

    private static function KeyFor($column)
    {
        if (str_ends_with($column, "_ID")) {
            return substr($column, 0, -3);
        }
        return $column;
    }
}
