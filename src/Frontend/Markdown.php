<?php

namespace Tirian\Frontend;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\DescriptionList\DescriptionListExtension;
use League\CommonMark\Extension\Footnote\FootnoteExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;

class Markdown
{
    // the ones github has, type => [title, icon]
    const ALERTS = [
        "note" => ["Note", "tirian-info"],
        "tip" => ["Tip", "tirian-success"],
        "important" => ["Important", "tirian-info"],
        "warning" => ["Warning", "tirian-warning"],
        "caution" => ["Caution", "tirian-error"],
    ];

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

        $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event) {
            $quotes = [];
            foreach ($event->getDocument()->iterator() as $node) {
                if ($node instanceof BlockQuote) {
                    $quotes[] = $node;
                }
            }
            foreach ($quotes as $quote) {
                self::MakeAlert($quote);
            }
        });

        self::$converters[$key] = new MarkdownConverter($environment);
        return self::$converters[$key];
    }

    // a quote that starts with a line like [!WARNING] becomes a box with a title
    private static function MakeAlert($quote)
    {
        $first = $quote->firstChild();
        if (!($first instanceof Paragraph)) {
            return;
        }

        // the parser can leave it in a few pieces
        $line = [];
        $text = "";
        $node = $first->firstChild();
        while ($node instanceof Text) {
            $line[] = $node;
            $text .= $node->getLiteral();
            $node = $node->next();
        }
        // it has to be the only thing on its line
        if ($node !== null && !($node instanceof Newline)) {
            return;
        }
        if (!preg_match('/^\[!(\w+)\]\s*$/', $text, $match)) {
            return;
        }
        $type = strtolower($match[1]);
        if (!isset(self::ALERTS[$type])) {
            return;
        }

        if ($node !== null) {
            $line[] = $node;
        }
        foreach ($line as $part) {
            $part->detach();
        }
        if (!$first->hasChildren()) {
            $first->detach();
        }

        $title = new Paragraph();
        $title->data->set("attributes/class", "markdown-alert-title " . self::ALERTS[$type][1]);
        $title->appendChild(new Text(self::ALERTS[$type][0]));
        $quote->prependChild($title);
        $quote->data->set("attributes/class", "markdown-alert markdown-alert-" . $type);
    }
}
