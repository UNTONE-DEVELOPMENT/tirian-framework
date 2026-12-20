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

        self::$converter = new MarkdownConverter($environment);
        return self::$converter;
    }
}
