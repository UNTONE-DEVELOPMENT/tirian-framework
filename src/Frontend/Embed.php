<?php

namespace Tirian\Frontend;

use Tirian\Config\FrameworkConfig;
use Tirian\Config\Project;

// og / twitter meta for link previews, set values in views and print with View::EmbedTags()
class Embed
{
    static $title = null;
    static $titleFormat = "{title}";
    static $description = null;
    static $image = null;
    static $bannerImage = null;
    static $url = null;
    static $type = "website";
    static $siteName = null;

    static function SetTitle($title)
    {
        self::$title = $title;
    }

    // what Title() puts around a page's title, like "{title} - Tirian"
    static function SetTitleFormat($format)
    {
        self::$titleFormat = $format;
    }

    // for the <title> tag, pages without a title get the site's name
    static function Title()
    {
        if (self::$title === null || self::$title == self::SiteName()) {
            return self::SiteName();
        }
        return str_replace("{title}", self::$title, self::$titleFormat);
    }

    static function SiteName()
    {
        if (self::$siteName !== null) {
            return self::$siteName;
        }
        return Project::Name();
    }

    static function SetDescription($description)
    {
        self::$description = $description;
    }

    // small square image
    static function SetImage($image)
    {
        self::$image = $image;
    }

    // wide image, switches twitter to the large card
    static function SetBannerImage($image)
    {
        self::$bannerImage = $image;
    }

    static function SetUrl($url)
    {
        self::$url = $url;
    }

    static function SetType($type)
    {
        self::$type = $type;
    }

    static function SetSiteName($name)
    {
        self::$siteName = $name;
    }

    static function Absolute($url)
    {
        if (preg_match('#^[a-z]+://#i', $url)) {
            return $url;
        }
        return rtrim(FrameworkConfig::Get("URL"), "/") . "/" . ltrim($url, "/");
    }

    static function Tags()
    {
        $url = self::$url;
        if ($url === null) {
            $url = self::Absolute($_SERVER['REQUEST_URI'] ?? "/");
        }

        $image = self::$bannerImage;
        if ($image === null) {
            $image = self::$image;
        }

        $card = "summary";
        if (self::$bannerImage !== null) {
            $card = "summary_large_image";
        }

        $tags = [];
        $tags[] = ["property", "og:type", self::$type];
        $tags[] = ["property", "og:site_name", self::SiteName()];
        $tags[] = ["property", "og:url", $url];
        $tags[] = ["property", "og:title", self::$title];
        $tags[] = ["property", "og:description", self::$description];
        if ($image !== null) {
            $tags[] = ["property", "og:image", self::Absolute($image)];
        }
        $tags[] = ["name", "twitter:card", $card];
        $tags[] = ["name", "twitter:title", self::$title];
        $tags[] = ["name", "twitter:description", self::$description];
        if ($image !== null) {
            $tags[] = ["name", "twitter:image", self::Absolute($image)];
        }

        $html = "";
        foreach ($tags as $tag) {
            if ($tag[2] === null) {
                continue;
            }
            $html .= '<meta ' . $tag[0] . '="' . e($tag[1]) . '" content="' . e($tag[2]) . '">' . "\n";
        }
        return $html;
    }
}
