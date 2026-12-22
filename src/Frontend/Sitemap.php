<?php

namespace Tirian\Frontend;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Utils\Utils;

// sitemap.xml, a view calls Cached() and adds its urls inside
class Sitemap
{
    // google's limit for one file
    const MAX_URLS = 50000;

    private static $urls = [];

    // the callback only runs when the file in storage/sitemaps is older than $seconds
    // sites with more than one domain pass $domain, never straight from the host header since it names the file
    static function Cached($seconds, $callback, $domain = null)
    {
        $file = self::FilePath($domain);

        if (is_file($file) && time() - filemtime($file) < $seconds) {
            $xml = file_get_contents($file);
        } else {
            self::$urls = [];
            $callback();
            $xml = self::Xml();
            self::Save($file, $xml);
        }

        header("Content-Type: application/xml; charset=utf-8");
        echo $xml;
    }

    // a path on this site or a full url, $lastmod is any date strtotime reads or a timestamp
    static function Add($path, $lastmod = null)
    {
        if (count(self::$urls) >= self::MAX_URLS) {
            throw new RuntimeException("A sitemap can't have more than " . self::MAX_URLS . " urls");
        }
        self::$urls[] = [Embed::Absolute($path), self::Date($lastmod)];
    }

    // every content view page under a prefix
    static function AddContent($prefix = "/")
    {
        foreach (Content::Pages($prefix) as $page) {
            $parts = [];
            foreach (explode("/", $page["path"]) as $part) {
                $parts[] = rawurlencode($part);
            }
            self::Add(implode("/", $parts));
        }
    }

    private static function Date($lastmod)
    {
        if ($lastmod === null) {
            return null;
        }

        $time = $lastmod;
        if (!is_int($time)) {
            $time = strtotime($time);
        }
        // empty dates like 0000-00-00 end up below 0
        if ($time === false || $time <= 0) {
            return null;
        }
        return date("Y-m-d", $time);
    }

    private static function Xml()
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (self::$urls as $url) {
            $xml .= "<url><loc>" . htmlspecialchars($url[0], ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, "UTF-8") . "</loc>";
            if ($url[1] !== null) {
                $xml .= "<lastmod>" . $url[1] . "</lastmod>";
            }
            $xml .= "</url>\n";
        }
        return $xml . "</urlset>\n";
    }

    private static function FilePath($domain)
    {
        if ($domain === null) {
            $domain = parse_url(FrameworkConfig::Get("URL"), PHP_URL_HOST);
            if (!is_string($domain)) {
                throw new RuntimeException("The sitemap needs URL in .env to be a full url, like https://example.com");
            }
        }

        $domain = strtolower($domain);
        if (!preg_match('/^[a-z0-9.-]+$/D', $domain)) {
            throw new RuntimeException("'$domain' is not a domain a sitemap can be saved for");
        }
        return Utils::GetStoragePath() . "/sitemaps/" . $domain . ".xml";
    }

    // written next to it and moved over, so nobody gets half a file
    private static function Save($file, $xml)
    {
        $folder = dirname($file);
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        $temp = $file . "." . bin2hex(random_bytes(6)) . ".tmp";
        if (file_put_contents($temp, $xml) !== strlen($xml)) {
            throw new RuntimeException("Can't write $temp, check who owns storage/sitemaps and that the disk isn't full");
        }
        rename($temp, $file);
    }
}
