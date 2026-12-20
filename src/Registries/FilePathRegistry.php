<?php

namespace Tirian\Registries;

// base for registries where the value is a file path and the key comes from the relative path
abstract class FilePathRegistry extends FileRegistry
{
    protected static function Relative($file, $root)
    {
        $base = rtrim($root[0], "/") . "/";
        return substr($file, strlen($base));
    }
}
