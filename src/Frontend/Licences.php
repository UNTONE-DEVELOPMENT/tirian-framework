<?php

namespace Tirian\Frontend;

use Tirian\Debug\Timings;
use Tirian\Utils\Utils;

// the open source packages a site is built with, for a licences page
// each one is ["name", "licenseName", "licenseText", "url", "dependencies"]
class Licences
{
    const LICENCE_FILES = ["LICENSE", "LICENSE.md", "LICENSE.txt", "LICENCE", "LICENCE.md", "COPYING", "license", "license.md", "license.txt"];

    // names already drawn, one package is only listed once
    private static $rendered = [];

    // js packages. a build saves them, a server with a downloaded frontend has no node_modules
    static function Frontend()
    {
        $file = self::BuiltFile();
        if (file_exists($file)) {
            $packages = json_decode(file_get_contents($file), true);
            if (is_array($packages)) {
                return $packages;
            }
        }
        return self::ReadNodeModules();
    }

    // harmony build calls this
    static function Write()
    {
        file_put_contents(self::BuiltFile(), json_encode(self::ReadNodeModules(), JSON_INVALID_UTF8_SUBSTITUTE));
    }

    // composer packages, without the dev ones
    static function Backend()
    {
        $vendor = Utils::GetRootPath() . "/vendor";
        $file = $vendor . "/composer/installed.json";
        if (!file_exists($file)) {
            return [];
        }

        $timing = new Timings("composer licences");
        $installed = json_decode(file_get_contents($file), true);
        $devPackages = $installed["dev-package-names"] ?? [];

        $packages = [];
        foreach ($installed["packages"] ?? [] as $package) {
            if (in_array($package["name"], $devPackages)) {
                continue;
            }

            $url = $package["homepage"] ?? null;
            if ($url == null) {
                $url = $package["source"]["url"] ?? "https://packagist.org/packages/" . $package["name"];
            }

            $packages[] = [
                "name" => $package["name"],
                "licenseName" => implode(", ", $package["license"] ?? []),
                "licenseText" => self::LicenceText($vendor . "/" . $package["name"]),
                "url" => $url,
                "dependencies" => [],
            ];
        }
        $timing->Finish();
        return $packages;
    }

    // prints the list, dependencies nested under what needs them
    static function Render($packages)
    {
        foreach ($packages as $package) {
            self::RenderPackage($package);
        }
    }

    private static function RenderPackage($package)
    {
        if (isset(self::$rendered[$package["name"]])) {
            return;
        }
        self::$rendered[$package["name"]] = true;

        $text = $package["licenseText"];
        if ($text === null) {
            $text = "(license text not found)";
            if (function_exists("trText")) {
                $text = trText("(license text not found)");
            }
        }
        // licence files wrap their lines, only empty lines are real breaks
        $text = str_replace("\n\n", "LFLFLLFLF", $text);
        $text = str_replace("\n", " ", $text);
        $text = str_replace("LFLFLLFLF", "\n\n", $text);

        echo "<div class='licence'>";
        echo "  <h3><a href='" . e($package["url"] ?? "") . "' target='_blank' rel='noopener noreferrer'>" . e($package["name"]) . "</a><span>" . e($package["licenseName"] ?? "") . "</span></h3>";
        echo "  <p>" . nl2br(e(trim($text))) . "</p>";

        if (!empty($package["dependencies"])) {
            echo "  <div>\n";
            foreach ($package["dependencies"] as $dependency) {
                self::RenderPackage($dependency);
            }
            echo "  </div>\n";
        }

        echo "</div>\n";
    }

    private static function BuiltFile()
    {
        return Utils::GetRootPath() . "/public/dist/licences.json";
    }

    // the frontend's dependencies and theirs, dev ones don't end up in the site
    private static function ReadNodeModules()
    {
        $frontend = Utils::GetRootPath() . "/frontend";
        if (!file_exists($frontend . "/package.json")) {
            return [];
        }

        $timing = new Timings("node licences");
        $root = json_decode(file_get_contents($frontend . "/package.json"), true);
        $seen = [];
        $packages = [];
        foreach (array_keys($root["dependencies"] ?? []) as $name) {
            $package = self::ReadPackage($name, $frontend, $seen);
            if ($package !== null) {
                $packages[] = $package;
            }
        }
        $timing->Finish();
        return $packages;
    }

    private static function ReadPackage($name, $from, &$seen)
    {
        if (isset($seen[$name])) {
            return null;
        }
        $seen[$name] = true;

        $folder = self::FindPackage($name, $from);
        if ($folder === null) {
            return null;
        }
        $json = json_decode(file_get_contents($folder . "/package.json"), true);

        $licenseName = $json["license"] ?? null;
        if (is_array($licenseName)) {
            $licenseName = $licenseName["type"] ?? null;
        }

        $dependencies = [];
        foreach (array_keys($json["dependencies"] ?? []) as $dependencyName) {
            $dependency = self::ReadPackage($dependencyName, $folder, $seen);
            if ($dependency !== null) {
                $dependencies[] = $dependency;
            }
        }

        return [
            "name" => $name,
            "licenseName" => $licenseName,
            "licenseText" => self::LicenceText($folder),
            "url" => "https://www.npmjs.com/package/" . $name,
            "dependencies" => $dependencies,
        ];
    }

    // the same way node looks: node_modules here, then in every folder above
    private static function FindPackage($name, $from)
    {
        // packages are symlinks, their own dependencies sit next to the real folder
        $folder = realpath($from);
        while ($folder !== false) {
            $candidate = $folder . "/node_modules/" . $name;
            if (file_exists($candidate . "/package.json")) {
                return $candidate;
            }
            $parent = dirname($folder);
            if ($parent === $folder) {
                break;
            }
            $folder = $parent;
        }
        return null;
    }

    // null when the package doesn't ship one
    private static function LicenceText($folder)
    {
        foreach (self::LICENCE_FILES as $file) {
            $path = $folder . "/" . $file;
            if (file_exists($path)) {
                $text = file_get_contents($path);
                if (trim($text) !== "") {
                    return str_replace("\r\n", "\n", $text);
                }
            }
        }
        return null;
    }
}
