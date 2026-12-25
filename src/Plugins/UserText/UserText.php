<?php

namespace Tirian\Plugins\UserText;

use HTMLPurifier;
use HTMLPurifier_Config;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\Extension\TaskList\TaskListItemMarker;
use League\CommonMark\MarkdownConverter;
use Tirian\Plugin;
use Tirian\Plugins\Session\Session;
use Tirian\Registries\DataControllers;

// bios, posts, descriptions: anything someone writes that other people get to see. markdown, some html and @mentions
// Render and Plain work without enabling it, that's only for mentions and the preview
class UserText extends Plugin
{
    const TAGS = [
        "p", "br", "hr", "h1", "h2", "h3", "h4", "h5", "h6", "div", "center", "span", "font",
        "strong", "b", "em", "i", "u", "s", "del", "small", "sub", "sup",
        "a", "img", "code", "pre", "blockquote", "ul", "ol", "li",
        "table", "caption", "thead", "tbody", "tfoot", "tr", "th", "td",
    ];
    const ALIGNED = ["p", "div", "h1", "h2", "h3", "h4", "h5", "h6", "hr", "table", "caption", "thead", "tbody", "tfoot", "tr", "th", "td"];
    const STYLES = [
        "color", "background-color", "font-size", "font-weight", "font-style", "text-align", "text-decoration", "opacity",
    ];

    // on its own, so not in an email, @name.example.com or @/name
    const MENTION = '/(?<![\w.+@\/-])@([a-zA-Z0-9_-]+)(?![\w@-]|\.[a-zA-Z0-9])/u';
    // an attribute can have a > in it
    const TAG = '/(<(?:"[^"]*"|\'[^\']*\'|[^\'">]++)*+>)/';
    // the rest of them stay text
    const MAX_MENTIONS = 100;

    private static $converter = null;
    private static $purifier = null;

    function Register()
    {
        // the preview is for people who are logged in
        if (Session::IsEnabled()) {
            $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\UserText\\DataControllers");
        }
    }

    // safe html, ready to go on the page
    static function Render($text)
    {
        // the order matters: html is allowed in the markdown, so cleaning comes after it and sees everything they wrote.
        // mentions come last, the cleaner would take their classes out. they only go between tags, and what goes in
        // is the site's own html, so nothing that was cleaned can come back
        return self::AddMentions(self::Clean($text));
    }

    // without any formatting, for link previews, Discord and notifications. it's not escaped
    static function Plain($text, $length = null)
    {
        $html = self::Clean($text);
        $html = preg_replace('/<(br|hr)[^>]*>|<\/(p|div|center|h[1-6]|li|blockquote|pre|tr|caption)>/', "\n", $html);
        $html = preg_replace('/<\/t[dh]>\s*/', " ", $html);
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, "UTF-8");
        $plain = preg_replace('/[^\S\n]+/u', " ", $plain);
        $plain = trim(preg_replace('/ ?\n\s*/u', "\n", $plain));

        if ($length !== null && mb_strlen($plain) > $length) {
            $plain = rtrim(mb_substr($plain, 0, $length - 1)) . "…";
        }
        return $plain;
    }

    private static function Clean($text)
    {
        if ($text === null || trim($text) === "") {
            return "";
        }
        // broken utf-8 makes the parser throw
        $text = mb_scrub($text, "UTF-8");
        // editors put a \ before every _, that would cut a link in half
        $text = preg_replace_callback('~https?://[^\s<>]+~', function ($match) {
            return str_replace("\\_", "_", $match[0]);
        }, $text);
        $html = self::Converter()->convert($text)->getContent();
        return trim(self::Purifier()->purify($html));
    }

    // Render does this already, it's for html you trust, like Markdown::Parse of your own text
    static function AddMentions($html)
    {
        if (!self::IsEnabled() || !str_contains($html, "@")) {
            return $html;
        }
        $provider = self::Instance()->Option("mentions");
        if ($provider === null) {
            return $html;
        }

        // text and tags in turns
        $parts = preg_split(self::TAG, $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $places = [];
        $handles = [];
        $inside = 0;
        foreach ($parts as $index => $part) {
            if ($index % 2 == 1) {
                if (preg_match('/^<(a|code|pre)\b/i', $part)) {
                    $inside++;
                }
                if (preg_match('/^<\/(a|code|pre)>/i', $part)) {
                    $inside--;
                }
                continue;
            }
            if ($inside > 0 || !preg_match_all(self::MENTION, $part, $matches)) {
                continue;
            }
            $places[] = $index;
            foreach ($matches[1] as $handle) {
                $handles[strtolower($handle)] = true;
            }
        }
        if (count($handles) == 0) {
            return $html;
        }

        // php makes numbers out of keys that look like one
        $handles = array_map("strval", array_keys($handles));
        $mentions = $provider(array_slice($handles, 0, self::MAX_MENTIONS));

        foreach ($places as $index) {
            $parts[$index] = preg_replace_callback(self::MENTION, function ($match) use ($mentions) {
                return $mentions[strtolower($match[1])] ?? $match[0];
            }, $parts[$index]);
        }
        return implode("", $parts);
    }

    private static function Converter()
    {
        if (self::$converter !== null) {
            return self::$converter;
        }

        $environment = new Environment([
            "html_input" => "allow",
            "allow_unsafe_links" => false,
            "renderer" => ["soft_break" => "<br>\n"],
            // nobody needs more, and it gets slow
            "max_nesting_level" => 20,
            "max_delimiters_per_line" => 500,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new AutolinkExtension());
        $environment->addExtension(new StrikethroughExtension());
        $environment->addExtension(new TableExtension());
        $environment->addExtension(new TaskListExtension());
        // before the one for quotes
        $environment->addBlockStartParser(new FaceParser(), 100);
        $environment->addRenderer(TaskListItemMarker::class, new TaskMarker(), 10);

        self::$converter = new MarkdownConverter($environment);
        return self::$converter;
    }

    private static function Purifier()
    {
        if (self::$purifier !== null) {
            return self::$purifier;
        }

        // start is what a markdown list that doesn't begin at 1 has
        $attributes = ["*.style", "a.href", "img.src", "img.alt", "font.color", "ol.start"];
        foreach (self::ALIGNED as $tag) {
            $attributes[] = $tag . ".align";
        }

        $config = HTMLPurifier_Config::createDefault();
        // it would write to its own folder in vendor
        $config->set("Cache.DefinitionImpl", null);
        $config->set("HTML.Doctype", "HTML 4.01 Transitional");
        $config->set("HTML.AllowedElements", self::TAGS);
        $config->set("HTML.AllowedAttributes", $attributes);
        $config->set("CSS.AllowedProperties", self::STYLES);
        // opacity counts as one of these, the list above still decides
        $config->set("CSS.AllowTricky", true);
        // it would use the file's name
        $config->set("Attr.DefaultImageAlt", "");
        $config->set("URI.AllowedSchemes", ["http" => true, "https" => true, "mailto" => true]);

        $config->getCSSDefinition()->info["font-size"] = new FontSize();
        $config->getHTMLDefinition()->info["a"]->attr_transform_post[] = new LinkRel();

        $config->getHTMLDefinition()->info["img"]->attr_transform_post[] = new ImageSource();

        self::$purifier = new HTMLPurifier($config);
        return self::$purifier;
    }
}
