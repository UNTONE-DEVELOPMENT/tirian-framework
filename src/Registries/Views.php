<?php

namespace Tirian\Registries;

use Tirian\Utils\Utils;

class Views extends FilePathRegistry
{
    protected static $recursive = true;

    protected static function DefaultRoots()
    {
        return [[Utils::GetRoutesPath() . "/Views", null]];
    }

    // Foo/Bar.php and Foo.Bar.php both become /foo/bar, GettingStarted becomes /getting_started, Index becomes /
    protected static function Entry($file, $root)
    {
        $name = substr(static::Relative($file, $root), 0, -4);
        return [static::KeyFor($name), $file];
    }

    // a view name like *Document or Admin/UserList to its key, /*document or /admin/user_list
    // [.] is a real dot, Sitemap[.]xml is /sitemap.xml
    static function KeyFor($name)
    {
        $name = str_replace("[.]", "\0", trim($name, "/"));
        $name = str_replace(".", "/", $name);
        $name = str_replace("\0", ".", $name);

        $parts = [];
        foreach (explode("/", $name) as $part) {
            $parts[] = self::RoutePart($part);
        }
        if ($parts[count($parts) - 1] == "index") {
            array_pop($parts);
        }
        return "/" . implode("/", $parts);
    }

    // snake_cases everything but {params} and {catchAlls*}, so {userId} stays as it is
    static function RoutePart($part)
    {
        $pieces = preg_split('/(\{\w+\*?\})/', $part, -1, PREG_SPLIT_DELIM_CAPTURE);

        $result = "";
        foreach ($pieces as $piece) {
            if (str_starts_with($piece, "{")) {
                $result .= $piece;
                continue;
            }
            $result .= Utils::SnakeCase($piece);
        }
        return $result;
    }

    // the ones in some other folder, for hosts from Routing::AddHost
    static function In($folder)
    {
        return static::Scan([$folder, null]);
    }

    // the view's name for its js and css, from where the file sits: Admin/UserList.php is Admin.UserList
    // on a host its name is in front, Hosts/Shop/Views/Cart.php is Shop.Cart
    static function NameOf($file)
    {
        foreach (array_reverse(static::Roots()) as $root) {
            $base = rtrim($root[0], "/") . "/";
            if (!str_starts_with($file, $base)) {
                continue;
            }
            $name = str_replace("/", ".", substr($file, strlen($base), -4));
            if ($root[1] !== null) {
                $name = $root[1] . "." . $name;
            }
            return $name;
        }
        return basename($file, ".php");
    }

    // parts starting with * (like *404) are never routed
    static function IsRouted($key)
    {
        foreach (explode("/", $key) as $part) {
            if (str_starts_with($part, "*")) {
                return false;
            }
        }
        return true;
    }
}
