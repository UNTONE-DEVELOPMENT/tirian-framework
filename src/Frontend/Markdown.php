<?php

namespace Tirian\Frontend;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

class Markdown
{
    // with and without heading anchors
    private static $converters = [];

    // github flavoured, headings get ids and a # link so pages can link to sections. $anchors false leaves those out
    static function Parse($text, $anchors = true)
    {
        if ($text === null) {
            return "";
        }
        return self::Converter($anchors)->convert($text)->getContent();
    }

    private static function Converter($anchors)
    {
        if (isset(self::$converters[(int)$anchors])) {
            return self::$converters[(int)$anchors];
        }

        $config = [
            "html_input" => "allow",
            "allow_unsafe_links" => false,
        ];
        if ($anchors) {
            $config["heading_permalink"] = [
                "symbol" => "#",
                "id_prefix" => "",
                "fragment_prefix" => "",
                "insert" => "after",
            ];
        }
        $environment = new Environment($config);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        if ($anchors) {
            $environment->addExtension(new HeadingPermalinkExtension());
        }

        // links to other content files become their page urls, so they survive moving the docs to another prefix
        $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event) {
            if (Content::$file == "") {
                return;
            }
            $walker = $event->getDocument()->walker();
            while ($step = $walker->next()) {
                $node = $step->getNode();
                if (!$step->isEntering() || !($node instanceof Link)) {
                    continue;
                }
                $url = Content::UrlFor(Content::$file, $node->getUrl());
                if ($url !== null) {
                    $node->setUrl($url);
                }
            }
        });

        self::$converters[(int)$anchors] = new MarkdownConverter($environment);
        return self::$converters[(int)$anchors];
    }
}
