<?php

namespace Tirian\Plugins\Translations;

use MessageFormatter;
use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Frontend\PageData;
use Tirian\Frontend\Vite;
use Tirian\Plugin;
use Tirian\Registries\HarmonyCommands;
use Tirian\Registries\Tasks;
use Tirian\Utils\Utils;

// tr() in php and lingui's t in js, both from the same po files
// english is what's written in the code, so it doesn't have a catalog
class Translations extends Plugin
{
    const SOURCE = "en";
    const COOKIE = "lang";

    // both empty unless another plugin sets them
    private static $wrapper = null;
    private static $localePicker = null;

    private $languages = null;
    private $locale = null;
    // catalog name => messages of the active locale, "" is the site's own
    private $catalogs = [];

    function Register()
    {
        if (!class_exists("MessageFormatter")) {
            throw new RuntimeException("Translations plugin needs the intl php extension");
        }

        $flags = $this->Option("flags", "/assets/flags/4x3/");
        $this->languages = new Languages($this->Option("languages", []), $flags, FrameworkConfig::IsDev());

        $this->AddRoot(HarmonyCommands::class, __DIR__ . "/Commands", "Tirian\\Plugins\\Translations\\Commands");
        $this->AddRoot(Tasks::class, __DIR__ . "/Tasks", "Tirian\\Plugins\\Translations\\Tasks");
        Vite::UseTranslations();
        require_once __DIR__ . "/functions.php";
    }

    function OnRequest()
    {
        // one url in every language, a cached page would stay in the old one after switching
        header("Vary: Cookie, Accept-Language", false);
    }

    // for a plugin that needs to know where every string ended up
    // gets the id and the translated text, returns the text. $jsFile is in the npm package's src and exports wrap(id, text)
    static function SetWrapper(callable $wrapper, $jsFile)
    {
        self::$wrapper = $wrapper;
        Vite::UseTranslations($jsFile);
    }

    // returns a code to use it no matter what the visitor picked, or null. js follows by itself
    static function SetLocalePicker(callable $picker)
    {
        self::$localePicker = $picker;
    }

    static function Locale()
    {
        $plugin = self::Instance();
        if ($plugin->locale === null) {
            $plugin->locale = $plugin->PickLocale();
        }
        return $plugin->locale;
    }

    // remembers it for a year too, codes the site doesn't have do nothing
    static function SetLocale($locale)
    {
        $plugin = self::Instance();
        if (!$plugin->languages->Has($locale)) {
            return;
        }

        $plugin->locale = $locale;
        $plugin->catalogs = [];
        if (PHP_SAPI != "cli") {
            setcookie(self::COOKIE, $locale, ["expires" => time() + 31536000, "path" => "/", "samesite" => "Lax"]);
        }
    }

    // for a picker: Code, EnglishName, Name, Flag, FlagUrl, Experimental and Hidden
    static function Languages()
    {
        return self::Instance()->languages->All();
    }

    // the po files
    static function Folder()
    {
        $folder = self::Instance()->Option("folder", "site/Translations");
        if (str_starts_with($folder, "/")) {
            return rtrim($folder, "/");
        }
        return Utils::GetRootPath() . "/" . rtrim($folder, "/");
    }

    static function Branch()
    {
        return self::Instance()->Option("branch", "main");
    }

    // same id lingui makes in js
    static function Id($message, $context = null)
    {
        $hash = hash("sha256", $message . "\x1F" . $context, true);
        return substr(strtr(base64_encode($hash), "+/", "-_"), 0, 6);
    }

    // translated plain text, not escaped
    static function Text($message, $values = null, $context = null)
    {
        $text = self::Instance()->Translate($message, $values, $context);
        if (self::$wrapper !== null) {
            return call_user_func(self::$wrapper, self::Id($message, $context), $text);
        }
        return $text;
    }

    // translated and html escaped, <0>...</0> in the message wraps in $tags[0], <0/> drops $tags[0] in as is
    static function Html($message, $values = null, $context = null, $tags = [])
    {
        // values can't sneak in their own tag markers
        if ($values !== null) {
            foreach ($values as $key => $value) {
                if (is_string($value)) {
                    $values[$key] = str_replace(["\u{E000}", "\u{E001}"], "", $value);
                }
            }
        }

        $text = self::Text($message, $values, $context);

        // tags get swapped to markers so they survive escaping
        $text = preg_replace('/<(\/?)(\d+)(\/?)>/', "\u{E000}$1$2$3\u{E001}", $text);

        return preg_replace_callback('/\x{E000}(\/?)(\d+)(\/?)\x{E001}/u', function ($match) use ($tags) {
            $index = (int)$match[2];
            if (!isset($tags[$index])) {
                return "";
            }
            if ($match[1] == "/" && $match[3] != "/") {
                return self::ClosingTags($tags[$index]);
            }
            return $tags[$index];
        }, e($text));
    }

    // closes every element the markup opened
    private static function ClosingTags($open)
    {
        preg_match_all('/<\s*([a-zA-Z0-9-]+)/', $open, $names);
        $close = "";
        foreach (array_reverse($names[1]) as $name) {
            $close .= "</" . $name . ">";
        }
        return $close;
    }

    // for text from the database, $catalog is a folder next to the po files
    // null when this exact text isn't translated, and always in english
    static function Lookup($catalog, $text, $context = null)
    {
        $plugin = self::Instance();
        if ($text === null || $text === "" || self::Locale() == Languages::DEBUG) {
            return null;
        }

        $messages = $plugin->Catalog($catalog);
        return $messages[self::Id(self::Normalise($text), $context)] ?? null;
    }

    // windows line endings and stray spaces shouldn't make it another string
    // whatever writes the pot for a catalog has to use this too, or the ids won't match
    static function Normalise($text)
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+\n/', "\n", $text);
        return trim($text);
    }

    // View::EmbedTags prints it, tirian/translations reads it
    static function DataTag()
    {
        return PageData::Tag("tirian-translations", [
            "locale" => self::Locale(),
            "messages" => (object)self::Instance()->Catalog(""),
            "languages" => self::Languages(),
            "debug" => self::Locale() == Languages::DEBUG,
        ]);
    }

    // cookie first, then the browser's languages, then english
    private function PickLocale()
    {
        if (self::$localePicker !== null) {
            $picked = call_user_func(self::$localePicker);
            if ($picked !== null && $this->languages->Has($picked)) {
                return $picked;
            }
        }

        $cookie = $_COOKIE[self::COOKIE] ?? null;
        if ($cookie !== null && $this->languages->Has($cookie)) {
            return $cookie;
        }

        foreach (explode(",", $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? "") as $part) {
            $tag = trim(explode(";", $part)[0]);
            if ($tag == "") {
                continue;
            }
            $match = $this->languages->Match($tag);
            if ($match !== null) {
                return $match;
            }
        }
        return self::SOURCE;
    }

    // id => message for the active locale, empty when it isn't compiled
    private function Catalog($name)
    {
        if (!isset($this->catalogs[$name])) {
            $this->catalogs[$name] = [];
            $locale = self::Locale();
            if ($locale != self::SOURCE && $locale != Languages::DEBUG) {
                $this->catalogs[$name] = Catalogs::Read($name, $locale);
            }
        }
        return $this->catalogs[$name];
    }

    private function Translate($message, $values, $context)
    {
        $locale = self::Locale();
        $id = self::Id($message, $context);

        if ($locale == Languages::DEBUG) {
            $text = $this->Format(self::SOURCE, Scramble::Message($message), $values);
            if ($text === null) {
                $text = $message;
            }
            return $id . " " . $text;
        }

        $messages = $this->Catalog("");
        if (isset($messages[$id])) {
            $text = $this->Format($locale, $messages[$id], $values);
            if ($text !== null) {
                return $text;
            }
        }

        $text = $this->Format(self::SOURCE, $message, $values);
        if ($text === null) {
            return $message;
        }
        return $text;
    }

    // null when icu can't do anything with it, a broken translation shouldn't take the page down
    private function Format($locale, $pattern, $values)
    {
        if (!str_contains($pattern, "{") && !str_contains($pattern, "'")) {
            return $pattern;
        }
        if ($values === null) {
            $values = [];
        }

        $formatter = MessageFormatter::create($locale, $pattern);
        if ($formatter === null) {
            error_log("Tirian: bad icu message for $locale: $pattern");
            return null;
        }
        $text = $formatter->format($values);
        if ($text === false) {
            error_log("Tirian: couldn't format an icu message for $locale: " . $formatter->getErrorMessage());
            return null;
        }
        return $text;
    }
}
