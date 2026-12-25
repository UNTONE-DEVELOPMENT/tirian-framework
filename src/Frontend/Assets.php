<?php

namespace Tirian\Frontend;

use RuntimeException;
use Tirian\DX\Problem;
use Tirian\Plugins\PageRouter\PageRouter;
use Tirian\Utils\Utils;

// script and style tags for the vite bundles
class Assets
{
    private static $dev = false;
    private static $manifest = null;
    private static $pages = null;

    static function DevPath()
    {
        return Utils::GetStoragePath() . "/dev.json";
    }

    // {"php": port, "reload": port} while harmony dev is running
    static function Dev()
    {
        if (self::$dev === false) {
            self::$dev = null;
            if (file_exists(self::DevPath())) {
                $data = json_decode(file_get_contents(self::DevPath()), true);
                if (is_array($data) && isset($data["reload"])) {
                    self::$dev = $data;
                }
            }
        }
        return self::$dev;
    }

    // view names become file names in src/JS/Views: "Foo.Bar" is Foo.Bar.js, "Item.{id}" is Item.id.js
    // "Wiki.{path*}" is Wiki.path.js, "Old[.]html" is Old.html.js
    static function ViewFile($name)
    {
        if ($name == "") {
            return null;
        }
        $name = str_replace("[.]", ".", $name);
        $name = str_replace(["{", "*}", "}"], "", $name);
        return "src/JS/Views/" . $name . ".js";
    }

    // dev uses the same built files as prod, it only adds the reload listener
    static function Tags($name)
    {
        $html = self::ProdTags(self::ViewFile($name));
        if (self::Dev() !== null) {
            $html .= self::ReloadTag(self::Dev()["reload"]);
        }
        return $html;
    }

    // a bundle from Vite::AddEntry without the site's own index.js, plus the view's script if it has one
    static function EntryTags($entry, $view = null)
    {
        $entries = [self::EntryKey($entry)];
        $file = self::ViewFile((string)$view);
        if ($file !== null && isset(self::Manifest()[$file])) {
            $entries[] = $file;
        }

        $html = self::BundleTags($entries);
        if (self::Dev() !== null) {
            $html .= self::ReloadTag(self::Dev()["reload"]);
        }
        return $html;
    }

    // the same for an entry the site's own vite.config.js added to build.rollupOptions.input
    // the css of everything it imports goes first, so its own wins
    static function SiteEntryTags($entry)
    {
        $html = self::BundleTags([self::EntryKey($entry)], true);
        if (self::Dev() !== null) {
            $html .= self::ReloadTag(self::Dev()["reload"]);
        }
        return $html;
    }

    // what the page router loads for a view by itself
    // kind is view (exports a View), styles (only imports css), plain (runs on its own) or none
    static function PageFiles($name)
    {
        $files = ["script" => null, "css" => [], "kind" => "none", "scopes" => []];
        $view = self::ViewFile((string)$name);
        $manifest = self::Manifest();
        if ($view === null || !isset($manifest[$view])) {
            return $files;
        }

        $css = [];
        $preload = [];
        $seen = [];
        self::Collect($manifest, $view, $css, $preload, $seen);
        foreach ($css as $file) {
            $files["css"][] = "/dist/" . $file;
        }

        $page = self::Pages()[$view];
        $files["kind"] = $page["kind"];
        $files["scopes"] = $page["scopes"];
        if ($page["kind"] == "view") {
            $files["script"] = "/dist/" . $manifest[$view]["file"];
        }
        return $files;
    }

    // changes with every build that changed something
    static function Revision()
    {
        $pages = [];
        if (PageRouter::IsEnabled()) {
            $pages = self::Pages();
        }
        return substr(hash("sha256", json_encode([self::Manifest(), $pages])), 0, 16);
    }

    // framework files have a different path on every machine, the entry's name is always the same
    private static function EntryKey($name)
    {
        foreach (self::Manifest() as $key => $item) {
            if (!empty($item["isEntry"]) && isset($item["name"]) && $item["name"] == $name) {
                return $key;
            }
        }
        throw new Problem("The frontend was built without $name!", "Restart <code>./harmony dev</code>, or run <code>./harmony build</code> again.");
    }

    private static function ReloadTag($port)
    {
        $url = "http://127.0.0.1:" . (int)$port . "/";
        $html = "<script>\n";
        $html .= "new EventSource(" . json_encode($url, JSON_UNESCAPED_SLASHES) . ").onmessage = function (event) {\n";
        $html .= "    if (event.data !== \"css\") {\n";
        $html .= "        location.reload();\n";
        $html .= "        return;\n";
        $html .= "    }\n";
        // dev css has no hash, a new query string refetches it. the old sheet stays until the new one loads
        $html .= "    for (const link of document.querySelectorAll(\"link[rel=stylesheet]\")) {\n";
        $html .= "        const href = new URL(link.href);\n";
        $html .= "        if (!href.pathname.startsWith(\"/dist/\")) {\n";
        $html .= "            continue;\n";
        $html .= "        }\n";
        $html .= "        href.searchParams.set(\"t\", Date.now());\n";
        $html .= "        const fresh = link.cloneNode();\n";
        $html .= "        fresh.href = href.href;\n";
        $html .= "        fresh.onload = function () {\n";
        $html .= "            link.remove();\n";
        $html .= "        };\n";
        $html .= "        link.after(fresh);\n";
        $html .= "    }\n";
        $html .= "};\n";
        $html .= "</script>\n";
        return $html;
    }

    private static function ProdTags($view)
    {
        $manifest = self::Manifest();
        $main = "src/index.js";
        if (!isset($manifest[$main])) {
            throw new RuntimeException("$main is not in the vite manifest, is frontend/src/index.js missing?");
        }

        $entries = [$main];
        if ($view !== null && isset($manifest[$view])) {
            $entries[] = $view;
        }
        return self::BundleTags($entries);
    }

    // $entries are manifest keys
    private static function BundleTags($entries, $importsFirst = false)
    {
        $manifest = self::Manifest();
        $css = [];
        $preload = [];
        $scripts = [];
        $seen = [];
        foreach ($entries as $entry) {
            self::Collect($manifest, $entry, $css, $preload, $seen, $importsFirst);
            $scripts[$entry] = $manifest[$entry]["file"];
        }

        $html = "";
        foreach ($css as $file) {
            $html .= '<link rel="stylesheet" href="' . e("/dist/" . $file) . '">' . "\n";
        }
        foreach ($preload as $file) {
            if (in_array($file, $scripts)) {
                continue;
            }
            $html .= '<link rel="modulepreload" href="' . e("/dist/" . $file) . '">' . "\n";
        }
        foreach ($scripts as $entry => $file) {
            $html .= self::ModuleTag("/dist/" . $file, str_starts_with($entry, "src/JS/Views/"));
        }
        return $html;
    }

    // css of the entry and of every chunk it imports, chunks go to preload
    private static function Collect($manifest, $key, &$css, &$preload, &$seen, $importsFirst = false)
    {
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;

        if (!isset($manifest[$key])) {
            throw new RuntimeException("Vite manifest has no entry '$key'");
        }
        $item = $manifest[$key];

        if (!$importsFirst) {
            self::AddCss($item, $css);
        }
        if (isset($item["imports"])) {
            foreach ($item["imports"] as $import) {
                self::Collect($manifest, $import, $css, $preload, $seen, $importsFirst);
                $file = $manifest[$import]["file"];
                if (!in_array($file, $preload)) {
                    $preload[] = $file;
                }
            }
        }
        if ($importsFirst) {
            self::AddCss($item, $css);
        }
    }

    private static function AddCss($item, &$css)
    {
        foreach ($item["css"] ?? [] as $file) {
            if (!in_array($file, $css)) {
                $css[] = $file;
            }
        }
    }

    private static function Manifest()
    {
        if (self::$manifest !== null) {
            return self::$manifest;
        }

        $file = Utils::GetRootPath() . "/public/dist/.vite/manifest.json";
        if (!file_exists($file)) {
            throw new Problem("Frontend is not built!", "Run <code>./harmony dev</code> while working on it, or <code>./harmony build</code> for a one-off build.");
        }
        $data = json_decode(file_get_contents($file), true);
        if (!is_array($data)) {
            throw new RuntimeException("public/dist/.vite/manifest.json is not valid json");
        }
        self::$manifest = $data;
        return $data;
    }

    // written by tirian/vite when the PageRouter plugin is on
    private static function Pages()
    {
        if (self::$pages !== null) {
            return self::$pages;
        }

        $file = Utils::GetRootPath() . "/public/dist/.vite/pages.json";
        if (!file_exists($file)) {
            throw new Problem("The frontend was built without the page router!", "Restart <code>./harmony dev</code>, or run <code>./harmony build</code> again.");
        }
        self::$pages = json_decode(file_get_contents($file), true);
        return self::$pages;
    }

    // page-script is how Tirian.Start() finds the view's script
    private static function ModuleTag($src, $isView = false)
    {
        $attributes = "";
        if ($isView) {
            $attributes = " page-script";
        }
        return '<script type="module" src="' . e($src) . '"' . $attributes . '></script>' . "\n";
    }
}
