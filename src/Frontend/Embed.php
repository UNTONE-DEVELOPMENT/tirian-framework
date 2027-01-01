<?php

namespace Tirian\Frontend;

use Tirian\Config\FrameworkConfig;
use Tirian\Config\Project;

// description, keywords and og / twitter meta for link previews, set values in views and print with View::EmbedTags()
class Embed
{
    static $title = null;
    static $titleFormat = "{title}";
    static $description = null;
    static $image = null;
    static $bannerImage = null;
    // [width, height] of those two
    static $imageSize = null;
    static $bannerSize = null;
    static $imageAlt = null;
    // SetBannerImage turns it on, set it to show a normal image large
    static $largeImage = false;
    // separated by commas, AddTags adds to them
    static $tags = "";
    // published_time, author, section and tags, from SetArticle
    static $article = null;
    // structured data for search engines, an array that ends up as json
    static $ld = null;
    static $locale = "en_GB";
    static $url = null;
    static $type = "website";
    static $siteName = null;
    // the bar next to previews on discord, like "#ff0000"
    static $color = null;
    static $discordCard = null;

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
        if ($description !== null) {
            $description = strip_tags($description);
        }
        self::$description = $description;
    }

    // keywords for this page, like "profiles,user_profile"
    static function AddTags($tags)
    {
        if (self::$tags != "") {
            self::$tags .= ",";
        }
        self::$tags .= $tags;
    }

    // small square image
    static function SetImage($image, $width = null, $height = null)
    {
        self::$image = $image;
        self::$imageSize = [$width, $height];
    }

    // wide image, switches twitter to the large card
    static function SetBannerImage($image, $width = null, $height = null)
    {
        self::$bannerImage = $image;
        self::$bannerSize = [$width, $height];
        self::$largeImage = true;
    }

    static function SetImageAlt($alt)
    {
        self::$imageAlt = $alt;
    }

    // for posts, $tags are separated by commas like in AddTags
    static function SetArticle($publishedTime, $author = "", $section = "", $tags = "")
    {
        self::$type = "article";
        self::$article = [
            "published_time" => $publishedTime,
            "author" => $author,
            "section" => $section,
            "tags" => $tags,
        ];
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

    static function SetColor($color)
    {
        self::$color = $color;
    }

    // a DiscordCard, discord shows it instead of everything else
    static function SetDiscordCard($card)
    {
        self::$discordCard = $card;
    }

    static function Absolute($url)
    {
        if (preg_match('#^[a-z]+://#i', $url)) {
            return $url;
        }
        return rtrim(FrameworkConfig::Get("URL"), "/") . "/" . ltrim($url, "/");
    }

    // a list from "a, b,c", without empty ones and doubles
    private static function SplitTags($tags)
    {
        $list = [];
        foreach (explode(",", $tags) as $tag) {
            $tag = trim($tag);
            if ($tag != "" && !in_array($tag, $list)) {
                $list[] = $tag;
            }
        }
        return $list;
    }

    // the page's title is one too, sites without tags don't get any
    private static function Keywords()
    {
        if (self::$tags == "") {
            return null;
        }
        return implode(",", self::SplitTags(self::$tags . "," . self::$title));
    }

    private static function ArticleTags()
    {
        if (self::$article === null) {
            return [];
        }

        $tags = [];
        $tags[] = ["name", "author", self::$article["author"]];
        $tags[] = ["property", "article:published_time", self::$article["published_time"]];
        $tags[] = ["property", "article:author", self::$article["author"]];
        $tags[] = ["property", "article:section", self::$article["section"]];
        foreach (self::SplitTags(self::$article["tags"]) as $tag) {
            $tags[] = ["property", "article:tag", $tag];
        }
        return $tags;
    }

    static function Tags()
    {
        $url = self::$url;
        if ($url === null) {
            $url = self::Absolute($_SERVER['REQUEST_URI'] ?? "/");
        }

        $image = self::$bannerImage;
        $size = self::$bannerSize;
        if ($image === null) {
            $image = self::$image;
            $size = self::$imageSize;
        }

        $card = "summary";
        if (self::$largeImage) {
            $card = "summary_large_image";
        }

        $tags = [];
        $tags[] = ["name", "description", self::$description];
        $tags[] = ["name", "keywords", self::Keywords()];
        $tags[] = ["property", "og:type", self::$type];
        $tags[] = ["property", "og:locale", self::$locale];
        $tags[] = ["property", "og:site_name", self::SiteName()];
        $tags[] = ["property", "og:url", $url];
        $tags[] = ["property", "og:title", self::$title];
        $tags[] = ["property", "og:description", self::$description];
        if ($image !== null) {
            $tags[] = ["property", "og:image", self::Absolute($image)];
            $tags[] = ["property", "og:image:width", $size[0] ?? null];
            $tags[] = ["property", "og:image:height", $size[1] ?? null];
            $tags[] = ["property", "og:image:alt", self::$imageAlt];
        }
        $tags = array_merge($tags, self::ArticleTags());
        $tags[] = ["name", "theme-color", self::$color];
        $tags[] = ["name", "twitter:card", $card];
        $tags[] = ["name", "twitter:title", self::$title];
        $tags[] = ["name", "twitter:description", self::$description];
        if ($image !== null) {
            $tags[] = ["name", "twitter:image", self::Absolute($image)];
        }

        $html = "";
        foreach ($tags as $tag) {
            if ($tag[2] === null || $tag[2] === "") {
                continue;
            }
            $html .= '<meta ' . $tag[0] . '="' . e($tag[1]) . '" content="' . e($tag[2]) . '">' . "\n";
        }
        if (self::$ld !== null) {
            $html .= '<script type="application/ld+json">' . PageData::Encode(self::$ld) . "</script>\n";
        }
        // discord goes back to the tags above without one
        if (self::$discordCard !== null) {
            $html .= self::$discordCard->Tag();
        }
        return $html;
    }
}
