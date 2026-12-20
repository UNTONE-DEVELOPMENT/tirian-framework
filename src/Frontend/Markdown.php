<?php

namespace Tirian\Frontend;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

class Markdown
{
    private static $converter = null;

    // github flavoured, headings get ids so pages can link to sections
    static function Parse($text)
    {
        if ($text === null) {
            return "";
        }
        return self::Converter()->convert($text)->getContent();
    }

    private static function Converter()
    {
        if (self::$converter !== null) {
            return self::$converter;
        }

        $environment = new Environment([
            "html_input" => "allow",
            "allow_unsafe_links" => false,
            "heading_permalink" => [
                "symbol" => "#",
                "id_prefix" => "",
                "fragment_prefix" => "",
                "insert" => "after",
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addExtension(new HeadingPermalinkExtension());

        self::$converter = new MarkdownConverter($environment);
        return self::$converter;
    }
}
