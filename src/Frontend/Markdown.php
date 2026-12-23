<?php

namespace Tirian\Frontend;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\DescriptionList\DescriptionListExtension;
use League\CommonMark\Extension\Footnote\FootnoteExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

class Markdown
{
    // one for each set of options
    private static $converters = [];

    // github flavoured, headings get ids and a # link so pages can link to sections. $anchors false leaves those out
    // $breaks true makes every new line a <br>. $safe true takes all html out, for text your users wrote
    static function Parse($text, $anchors = true, $breaks = false, $safe = false)
    {
        if ($text === null) {
            return "";
        }
        return self::Converter($anchors, $breaks, $safe)->convert($text)->getContent();
    }

    private static function Converter($anchors, $breaks, $safe)
    {
        $key = (int)$anchors . (int)$breaks . (int)$safe;
        if (isset(self::$converters[$key])) {
            return self::$converters[$key];
        }

        $config = [
            "html_input" => $safe ? "strip" : "allow",
            "allow_unsafe_links" => false,
        ];
        if ($breaks) {
            $config["renderer"] = ["soft_break" => "<br>\n"];
        }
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
        $environment->addExtension(new DescriptionListExtension());
        $environment->addExtension(new FootnoteExtension());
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

        self::$converters[$key] = new MarkdownConverter($environment);
        return self::$converters[$key];
    }
}
