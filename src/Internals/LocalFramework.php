<?php

namespace Tirian\Internals;

use RuntimeException;

// swaps vendor/tirian/framework for a symlink to a local checkout while developing
class LocalFramework
{
    public static $repository = "https://github.com/UNTONE-DEVELOPMENT/tirian-framework.git";
    public static $constraint = "~0.0.1";

    static function InstallPath($root)
    {
        return $root . "/vendor/tirian/framework";
    }

    static function IsLinked($root)
    {
        return is_link(self::InstallPath($root));
    }

    // absolute path the link points at, null when not linked
    static function Target($root)
    {
        if (!self::IsLinked($root)) {
            return null;
        }
        $target = realpath(self::InstallPath($root));
        if ($target === false) {
            return null;
        }
        return $target;
    }

    // returns packages the local framework needs that the site doesn't have installed
    static function Link($root, $framework)
    {
        $folder = realpath($framework);
        if ($folder === false) {
            throw new RuntimeException("Framework path $framework does not exist");
        }
        $data = json_decode((string)@file_get_contents($folder . "/composer.json"), true);
        if (!is_array($data) || !isset($data["name"]) || $data["name"] != "tirian/framework") {
            throw new RuntimeException("$folder is not a tirian-framework checkout");
        }

        $path = self::InstallPath($root);
        if (!is_link($path) && !is_dir($path)) {
            throw new RuntimeException("vendor/tirian/framework is missing, run composer install first");
        }

        // worked out before the installed copy goes, Scaffold might not be loaded yet
        $relative = Scaffold::RelativePath(realpath(dirname($path)), $folder);
        $missing = self::MissingPackages($root, $data);

        if (is_link($path)) {
            unlink($path);
        } else {
            self::RemoveFolder($path);
        }
        // relative, so it survives both folders moving together
        symlink($relative, $path);

        return $missing;
    }

    // newest tag on the framework repository by version, null when there are none
    static function NewestTag()
    {
        $result = Shell::Capture("git ls-remote --tags " . escapeshellarg(self::$repository), getcwd());
        if ($result[0] != 0) {
            throw new RuntimeException("Could not list framework tags:\n" . $result[1]);
        }

        $newest = null;
        foreach (explode("\n", $result[1]) as $line) {
            // annotated tags show up twice, the second time with ^{} on the end
            if (!preg_match('#refs/tags/([^^]+)$#', trim($line), $match)) {
                continue;
            }
            $tag = $match[1];
            if ($newest === null || version_compare(ltrim($tag, "v"), ltrim($newest, "v"), ">")) {
                $newest = $tag;
            }
        }
        return $newest;
    }

    static function Unlink($root)
    {
        if (self::IsLinked($root)) {
            unlink(self::InstallPath($root));
        }
    }

    private static function MissingPackages($root, $data)
    {
        $installed = [];
        $json = json_decode((string)@file_get_contents($root . "/vendor/composer/installed.json"), true);
        if (is_array($json) && isset($json["packages"])) {
            foreach ($json["packages"] as $package) {
                $installed[] = $package["name"];
            }
        }

        $missing = [];
        $require = [];
        if (isset($data["require"])) {
            $require = $data["require"];
        }
        foreach ($require as $name => $version) {
            // platform requirements aren't packages
            if ($name == "php" || str_starts_with($name, "ext-")) {
                continue;
            }
            if (!in_array($name, $installed)) {
                $missing[] = $name;
            }
        }
        return $missing;
    }

    // never follows symlinks inside, only removes the links themselves
    private static function RemoveFolder($folder)
    {
        foreach (scandir($folder) as $item) {
            if ($item == "." || $item == "..") {
                continue;
            }
            $path = $folder . "/" . $item;
            if (is_dir($path) && !is_link($path)) {
                self::RemoveFolder($path);
            } else {
                unlink($path);
            }
        }
        rmdir($folder);
    }
}
