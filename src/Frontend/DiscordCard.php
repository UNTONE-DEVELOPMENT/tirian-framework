<?php

namespace Tirian\Frontend;

use Tirian\Config\FrameworkConfig;

// what discord shows instead of the normal link preview, give it to Embed::SetDiscordCard()
// things go in from top to bottom and empty ones are left out. when it's too big for discord it takes things out from
// the bottom up, one picture, link or field at a time, so put what matters first
// https://docs.discord.com/developers/link-previews/component-embeds
class DiscordCard
{
    // discord ignores the whole card when it's over any of these
    const MAX_BYTES = 3000;
    const MAX_COMPONENTS = 40;
    const MAX_IMAGES = 10;

    const MAX_FOLDS = 10;
    const MAX_BUTTONS = 5;
    const MAX_MENU = 8;

    private $color = null;
    private $parts = [];

    // $color is the bar on the left, like "#ff0000"
    function __construct($color = null)
    {
        if ($color !== null) {
            $this->color = hexdec(ltrim($color, "#"));
        }
    }

    // whether the page is being loaded for a preview, nobody else needs the card. always true in dev
    static function Wanted()
    {
        if (FrameworkConfig::Get("DEV")) {
            return true;
        }
        return str_contains($_SERVER["HTTP_USER_AGENT"] ?? "", "Discordbot");
    }

    // the title with a small image on the right. $info goes in a row under it, $quote is a longer text like a bio
    function Header($title, $url, $info = [], $quote = "", $image = null, $alt = "", $text = "")
    {
        $this->parts[] = [
            "is" => "header",
            "title" => $title,
            "url" => $url,
            "info" => self::WithoutEmpty($info),
            "quote" => trim((string)$quote),
            "image" => $image,
            "alt" => $alt,
            "text" => trim((string)$text),
        ];
    }

    // images are ["url" => ..., "alt" => ..., "width" => ..., "height" => ...], only the url has to be there
    function Gallery($images)
    {
        $this->parts[] = ["is" => "gallery", "images" => array_values($images)];
    }

    // shows the first wide image big and gives back the others, tall ones would take up the whole chat
    function Highlight($images)
    {
        foreach ($images as $index => $image) {
            if (($image["width"] ?? 0) <= ($image["height"] ?? 0) * 1.2) continue;

            $this->Gallery([$image]);
            unset($images[$index]);
            break;
        }
        return array_values($images);
    }

    // name => value, every one gets its own line. a value can be a list too
    function Fields($fields)
    {
        $lines = [];
        foreach ($fields as $name => $value) {
            if (is_array($value)) {
                $value = implode(", ", $value);
            }
            $value = trim(preg_replace('/\s+/u', " ", (string)$value));
            if ($value === "") continue;
            $lines[] = "**" . self::Escape($name) . "** " . self::Escape(self::Cut($value, 100));
        }
        $this->parts[] = ["is" => "list", "lines" => $lines, "between" => "\n"];
    }

    // [["text" => ..., "url" => ...], ...] in a row
    function Links($links)
    {
        $lines = [];
        foreach ($links as $link) {
            $lines[] = self::Link($link["text"], $link["url"]);
        }
        $this->parts[] = ["is" => "list", "lines" => $lines, "between" => " · "];
    }

    function LinkList($links)
    {
        $lines = [];
        foreach ($links as $link) {
            $line = "- " . self::Link($link["text"], $link["url"]);
            if (($link["after"] ?? "") !== "") {
                $line .= " " . self::Escape($link["after"]);
            }
            $lines[] = $line;
        }
        $this->parts[] = ["is" => "list", "lines" => $lines, "between" => "\n"];
    }

    // discord's markdown, use Escape() on anything a user wrote
    function Text($text)
    {
        $this->parts[] = ["is" => "text", "text" => (string)$text];
    }

    // unlike Text this can be left out when the card is too big
    function LongText($text)
    {
        $lines = [];
        if (trim((string)$text) !== "") {
            $lines[] = $text;
        }
        $this->parts[] = ["is" => "list", "lines" => $lines, "between" => "\n"];
    }

    // markdown with a small image on the right
    function Section($text, $image)
    {
        $this->parts[] = ["is" => "section", "text" => $text, "image" => $image];
    }

    // small and grey, markdown too
    function Small($text)
    {
        $this->Text("-# " . $text);
    }

    function Line()
    {
        $this->parts[] = ["is" => "line"];
    }

    // a row that opens when it's clicked, the callback fills it. ones after each other become one list
    function Fold($label, $description, $callback)
    {
        $outside = $this->parts;
        $this->parts = [];
        $callback($this);
        $inside = $this->parts;

        $this->parts = $outside;
        $this->parts[] = ["is" => "fold", "label" => $label, "description" => $description, "parts" => $inside];
    }

    // text => url, the ones in $menu go behind a ... button at the end
    function Buttons($buttons, $menu = [])
    {
        $row = [];
        foreach ($buttons as $label => $url) {
            $row[] = ["type" => 2, "style" => 5, "label" => self::Cut($label, 80), "url" => Embed::Absolute($url)];
        }

        $items = [];
        foreach ($menu as $label => $url) {
            $items[] = ["type" => 26, "style" => 3, "label" => self::Cut($label, 80), "url" => Embed::Absolute($url)];
        }
        if (count($items) > 0) {
            $row = array_slice($row, 0, self::MAX_BUTTONS - 1);
            $row[] = ["type" => 25, "groups" => [["components" => array_slice($items, 0, self::MAX_MENU)]]];
        }
        $this->parts[] = ["is" => "buttons", "row" => array_slice($row, 0, self::MAX_BUTTONS)];
    }

    // for Text and Small
    static function Link($text, $url)
    {
        return "[" . self::LinkText($text) . "](" . Embed::Absolute($url) . ")";
    }

    // discord ignores \ in here, so a name like ](https://evil.site)[ could change where the link goes
    private static function LinkText($text)
    {
        $text = (string)$text;
        $open = 0;
        $safe = !str_contains($text, "](");
        foreach (str_split($text) as $character) {
            if ($character === "[") {
                $open++;
            }
            if ($character === "]") {
                $open--;
            }
            if ($open < 0) {
                $safe = false;
            }
        }
        if ($open !== 0) {
            $safe = false;
        }

        if (!$safe) {
            return str_replace(["[", "]"], ["(", ")"], $text);
        }
        return $text;
    }

    // discord shows it in everyone's own language and timezone, takes a unix time
    static function Date($time)
    {
        return "<t:" . $time . ":D>";
    }

    // shows text exactly like it was typed, links in it don't work either
    static function Escape($text)
    {
        $text = preg_replace('/[\\\\*_~`|\[\]<:@]/u', '\\\\$0', (string)$text);
        // these only do something at the start of a line
        $text = preg_replace('/^(\s*)([#>+-])/mu', '$1\\\\$2', $text);
        return preg_replace('/^(\s*\d+)([.)])/mu', '$1\\\\$2', $text);
    }

    // for the head, Embed prints it. null when there's nothing in it or it can't get small enough
    function Tag()
    {
        $json = $this->Json();
        if ($json === null) {
            return null;
        }
        return '<script id="discord:component-embed" type="application/json">' . $json . "</script>\n";
    }

    function Json()
    {
        $parts = $this->parts;
        while (true) {
            $components = self::Render($parts);
            if (count($components) == 0) {
                return null;
            }
            $json = $this->Encode($components);
            if (self::Fits($components, $json)) {
                return $json;
            }
            if (!self::Shrink($parts)) {
                return null;
            }
        }
    }

    private function Encode($components)
    {
        $box = ["type" => 17, "components" => $components];
        if ($this->color !== null) {
            $box["accent_color"] = $this->color;
        }
        $json = json_encode(["component" => $box], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        // nothing in it can close the script tag
        return str_replace("<", "\\u003C", $json);
    }

    private static function Fits($components, $json)
    {
        // the box around it is one too
        return strlen($json) <= self::MAX_BYTES
            && self::CountComponents($components) + 1 <= self::MAX_COMPONENTS
            && self::CountImages($components) <= self::MAX_IMAGES;
    }

    // takes out the last thing that can go, false when there's nothing left
    private static function Shrink(&$parts)
    {
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $part = &$parts[$i];

            if ($part["is"] == "fold" && self::Shrink($part["parts"])) {
                return true;
            }
            if ($part["is"] == "gallery" && count($part["images"]) > 0) {
                array_pop($part["images"]);
                return true;
            }
            if ($part["is"] == "list" && count($part["lines"]) > 0) {
                array_pop($part["lines"]);
                return true;
            }
            if ($part["is"] == "header" && $part["quote"] !== "") {
                $length = (int)(mb_strlen($part["quote"]) * 0.7);
                if ($length < 30) {
                    $part["quote"] = "";
                } else {
                    $part["quote"] = self::Cut($part["quote"], $length);
                }
                return true;
            }
            unset($part);
        }
        return false;
    }

    // our parts to discord's components, without the empty ones
    private static function Render($parts)
    {
        $components = [];
        foreach ($parts as $part) {
            if ($part["is"] == "header") {
                $components[] = self::RenderHeader($part);
            }
            if ($part["is"] == "section") {
                $components[] = [
                    "type" => 9,
                    "components" => [["type" => 10, "content" => $part["text"]]],
                    "accessory" => ["type" => 11] + self::Media($part["image"], ""),
                ];
            }
            if ($part["is"] == "text" && trim($part["text"]) !== "") {
                $components[] = ["type" => 10, "content" => $part["text"]];
            }
            if ($part["is"] == "list" && count($part["lines"]) > 0) {
                $components[] = ["type" => 10, "content" => implode($part["between"], $part["lines"])];
            }
            if ($part["is"] == "gallery" && count($part["images"]) > 0) {
                $items = [];
                foreach ($part["images"] as $image) {
                    $items[] = self::Media($image["url"], $image["alt"] ?? "");
                }
                $components[] = ["type" => 12, "items" => $items];
            }
            if ($part["is"] == "buttons" && count($part["row"]) > 0) {
                $components[] = ["type" => 1, "components" => $part["row"]];
            }
            if ($part["is"] == "line") {
                $components[] = ["type" => 14];
            }
            if ($part["is"] == "fold") {
                $inside = self::Render($part["parts"]);
                if (count($inside) == 0) continue;

                $fold = ["label" => self::Cut($part["label"], 100), "components" => $inside];
                if ((string)$part["description"] !== "") {
                    $fold["description"] = self::Cut($part["description"], 100);
                }

                $last = count($components) - 1;
                if ($last >= 0 && $components[$last]["type"] == 24 && count($components[$last]["items"]) < self::MAX_FOLDS) {
                    $components[$last]["items"][] = $fold;
                } else {
                    $components[] = ["type" => 24, "items" => [$fold]];
                }
            }
        }
        return $components;
    }

    private static function RenderHeader($part)
    {
        $lines = ["## " . self::Link($part["title"], $part["url"])];
        if ($part["text"] !== "") {
            $lines[] = $part["text"];
        }
        if (count($part["info"]) > 0) {
            $info = array_map([self::class, "Escape"], $part["info"]);
            $info[0] = "**" . $info[0] . "**";
            $lines[] = implode(" · ", $info);
        }
        if ($part["quote"] !== "") {
            foreach (explode("\n", self::Escape($part["quote"])) as $line) {
                $lines[] = "> " . $line;
            }
        }

        $text = ["type" => 10, "content" => implode("\n", $lines)];
        if ($part["image"] === null) {
            return $text;
        }
        return [
            "type" => 9,
            "components" => [$text],
            "accessory" => ["type" => 11] + self::Media($part["image"], $part["alt"]),
        ];
    }

    private static function Media($url, $alt)
    {
        $media = ["media" => ["url" => Embed::Absolute($url)]];
        if ((string)$alt !== "") {
            $media["description"] = self::Cut($alt, 150);
        }
        return $media;
    }

    private static function WithoutEmpty($list)
    {
        $filled = [];
        foreach ($list as $item) {
            if (trim((string)$item) !== "") {
                $filled[] = $item;
            }
        }
        return $filled;
    }

    private static function Cut($text, $length)
    {
        $text = (string)$text;
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $length - 1)) . "…";
    }

    private static function CountComponents($components)
    {
        $count = 0;
        foreach ($components as $component) {
            $count++;
            $count += self::CountComponents($component["components"] ?? []);
            if (isset($component["accessory"])) {
                $count++;
            }
            if ($component["type"] == 24) {
                foreach ($component["items"] as $fold) {
                    $count += self::CountComponents($fold["components"]);
                }
            }
            foreach ($component["groups"] ?? [] as $group) {
                $count += count($group["components"]);
            }
        }
        return $count;
    }

    // the small ones next to text don't count
    private static function CountImages($components)
    {
        $count = 0;
        foreach ($components as $component) {
            if ($component["type"] == 12) {
                $count += count($component["items"]);
            }
            if ($component["type"] == 24) {
                foreach ($component["items"] as $fold) {
                    $count += self::CountImages($fold["components"]);
                }
            }
        }
        return $count;
    }
}
