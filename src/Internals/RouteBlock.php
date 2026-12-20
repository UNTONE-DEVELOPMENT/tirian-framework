<?php

namespace Tirian\Internals;

use RuntimeException;
use Tirian\Debug\Timings;
use Tirian\Registries\RouteExtensions;

// the <$route ... $> header of a view or api file
class RouteBlock
{
    public $file = "";
    // exact bytes of the header, including the newline after $>
    public $header = "";
    // [[key, args], ...] in written order
    public $entries = [];
    private $ordered = [];

    static function Load($file)
    {
        $block = new RouteBlock();
        $block->file = $file;

        $text = file_get_contents($file);
        $position = strpos($text, '<$route');
        if ($position === false) {
            return $block;
        }
        if ($position !== 0) {
            throw new RuntimeException("Route block in $file must be the very first bytes of the file (no BOM, whitespace or code before it)");
        }

        $end = strpos($text, '$>');
        if ($end === false) {
            throw new RuntimeException("Route block in $file is never closed with \$>");
        }

        $length = $end + 2;
        if (substr($text, $length, 2) == "\r\n") {
            $length += 2;
        } elseif (substr($text, $length, 1) == "\n") {
            $length += 1;
        }
        $block->header = substr($text, 0, $length);

        $inner = substr($text, 7, $end - 7);
        $block->entries = self::ParseLines($inner, $file);
        $block->Prepare();
        return $block;
    }

    static function ParseLines($inner, $file)
    {
        $entries = [];
        foreach (preg_split('/\r\n|\n/', $inner) as $line) {
            $line = trim($line);
            if ($line == "") {
                continue;
            }

            $split = preg_split('/\s+/', $line, 2);
            $key = $split[0];
            $args = [];
            if (isset($split[1])) {
                $args = self::ParseArgs($split[1]);
            }
            $entries[] = [$key, $args];
        }
        return $entries;
    }

    static function ParseArgs($text)
    {
        $args = [];
        foreach (explode(",", $text) as $arg) {
            $arg = trim($arg);
            if (preg_match('/^-?\d+$/', $arg)) {
                $args[] = (int)$arg;
                continue;
            }
            $args[] = trim($arg, "\"'");
        }
        return $args;
    }

    function IsEmpty()
    {
        return count($this->entries) == 0;
    }

    function Keys()
    {
        $keys = [];
        foreach ($this->entries as $entry) {
            $keys[] = $entry[0];
        }
        return $keys;
    }

    // checks keys, runs Parse() on every extension and fixes the run order
    function Prepare()
    {
        $this->ordered = self::Order($this->entries, $this->file);
    }

    // used for attribute routes, same shape as block lines: ['adminOnly', 'rateLimit' => [30, 60]]
    static function FromArray($route, $where)
    {
        $block = new RouteBlock();
        $block->file = $where;
        foreach ($route as $key => $value) {
            if (is_int($key)) {
                $block->entries[] = [$value, []];
                continue;
            }
            if (!is_array($value)) {
                $value = [$value];
            }
            $block->entries[] = [$key, $value];
        }
        $block->Prepare();
        return $block;
    }

    static function Order($entries, $where)
    {
        $items = [];
        foreach ($entries as $index => $entry) {
            $key = $entry[0];
            if (!RouteExtensions::Has($key)) {
                throw new RuntimeException("Unknown route key '$key' in $where");
            }
            $class = RouteExtensions::Get($key);
            $instance = new $class();
            $instance->Parse($entry[1]);
            $items[$index] = [
                "key" => $key,
                "args" => $entry[1],
                "instance" => $instance,
                "before" => $class::$before,
                "after" => $class::$after,
            ];
        }

        // edges[a] = list of items that must come after a
        $edges = [];
        foreach ($items as $index => $item) {
            $edges[$index] = [];
        }

        foreach ($items as $a => $itemA) {
            foreach ($items as $b => $itemB) {
                if ($a == $b) {
                    continue;
                }
                if (self::RunsBefore($itemA, $itemB)) {
                    $edges[$a][$b] = true;
                }
            }
        }

        $incoming = [];
        foreach ($items as $index => $item) {
            $incoming[$index] = 0;
        }
        foreach ($edges as $from => $targets) {
            foreach ($targets as $to => $yes) {
                $incoming[$to]++;
            }
        }

        $result = [];
        $left = array_keys($items);
        while (count($left) > 0) {
            $next = null;
            foreach ($left as $index) {
                if ($incoming[$index] == 0) {
                    $next = $index;
                    break;
                }
            }
            if ($next === null) {
                $names = [];
                foreach ($left as $index) {
                    $names[] = $items[$index]["key"];
                }
                throw new RuntimeException("Route extension order has a cycle in $where between: " . implode(", ", $names));
            }

            $result[] = $items[$next];
            $left = array_values(array_diff($left, [$next]));
            foreach ($edges[$next] as $to => $yes) {
                $incoming[$to]--;
            }
        }
        return $result;
    }

    // true when a has to run before b, by either side's declaration
    private static function RunsBefore($a, $b)
    {
        if ($a["key"] == $b["key"]) {
            return false;
        }

        $explicitAB = false;
        if (in_array($b["key"], $a["before"]) || in_array($a["key"], $b["after"])) {
            $explicitAB = true;
        }
        $explicitBA = false;
        if (in_array($a["key"], $b["before"]) || in_array($b["key"], $a["after"])) {
            $explicitBA = true;
        }

        // naming each other directly always beats the "*" rules
        if ($explicitAB || $explicitBA) {
            return $explicitAB;
        }

        // "*" means everything that doesn't say "*" itself
        if (in_array("*", $a["before"]) && !in_array("*", $b["before"])) {
            return true;
        }
        if (in_array("*", $b["after"]) && !in_array("*", $a["after"])) {
            return true;
        }
        return false;
    }

    function Run()
    {
        foreach ($this->ordered as $item) {
            $timing = new Timings("route:" . $item["key"]);
            $item["instance"]->Before($item["args"]);
            $timing->Finish();
        }
    }
}
