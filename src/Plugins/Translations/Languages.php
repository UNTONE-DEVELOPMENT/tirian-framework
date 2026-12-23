<?php

namespace Tirian\Plugins\Translations;

use RuntimeException;

// the languages a site turned on
class Languages
{
    const DEBUG = "debug";

    // code => english name, own name, flag. the code is also the po file's name
    const KNOWN = [
        "ar" => ["Arabic", "العربية", "arab"],
        "bg" => ["Bulgarian", "Български", "bg"],
        "ca" => ["Catalan", "Català", "es-ct"],
        "zh_Hans" => ["Chinese (Simplified)", "简体中文", "cn"],
        "zh_Hant" => ["Chinese (Traditional)", "繁體中文", "tw"],
        "cs" => ["Czech", "Čeština", "cz"],
        "da" => ["Danish", "Dansk", "dk"],
        "nl" => ["Dutch", "Nederlands", "nl"],
        "eo" => ["Esperanto", "Esperanto", "eo"],
        "fil" => ["Filipino", "Filipino", "ph"],
        "fi" => ["Finnish", "Suomi", "fi"],
        "fr" => ["French", "Français", "fr"],
        "de" => ["German", "Deutsch", "de"],
        "el" => ["Greek", "Ελληνικά", "gr"],
        "he" => ["Hebrew", "עברית", "il"],
        "hu" => ["Hungarian", "Magyar", "hu"],
        "ig" => ["Igbo", "Asụsụ Igbo", "ng"],
        "id" => ["Indonesian", "Bahasa Indonesia", "id"],
        "it" => ["Italian", "Italiano", "it"],
        "ja" => ["Japanese", "日本語", "jp"],
        "ko" => ["Korean", "한국어", "kr"],
        "ms" => ["Malay", "Bahasa Melayu", "my"],
        "nb_NO" => ["Norwegian", "Norsk", "no"],
        "pl" => ["Polish", "Polski", "pl"],
        "pt_BR" => ["Portuguese (Brazil)", "Português (Brasil)", "br"],
        "pt_PT" => ["Portuguese (Portugal)", "Português (Portugal)", "pt"],
        "ro" => ["Romanian", "Română", "ro"],
        "ru" => ["Russian", "Русский", "ru"],
        "sr" => ["Serbian", "Српски", "rs"],
        "es" => ["Spanish", "Español", "es"],
        "es_MX" => ["Spanish (Mexico)", "Español (México)", "mx"],
        "sv" => ["Swedish", "Svenska", "se"],
        "tr" => ["Turkish", "Türkçe", "tr"],
        "uk" => ["Ukrainian", "Українська", "ua"],
        "vi" => ["Vietnamese", "Tiếng Việt", "vn"],
        "cy" => ["Welsh", "Cymraeg", "gb-wls"],
    ];

    // browser languages that don't line up with a code by themselves
    const ALIASES = [
        "no" => "nb_NO",
        "nn" => "nb_NO",
        "tl" => "fil",
    ];

    private $languages = [];

    // $picked is codes, or code => ["experimental" => true, "hidden" => true]
    // experimental ones have to be picked by hand, hidden ones are left out of the picker too but still work
    function __construct($picked, $flags, $debug)
    {
        $settings = [];
        foreach ($picked as $code => $options) {
            if (is_int($code)) {
                $code = $options;
                $options = [];
            }
            if ($code == Translations::SOURCE) {
                continue;
            }
            if (!isset(self::KNOWN[$code])) {
                throw new RuntimeException("Translations doesn't know the language '$code', the list is in Languages.php");
            }
            $settings[$code] = $options;
        }

        $this->Add(Translations::SOURCE, ["English", "English", "gb"], $flags, []);
        if ($debug) {
            $this->Add(self::DEBUG, ["Message IDs", "Debug", "xx"], $flags, ["experimental" => true]);
        }
        // in this list's order, not the site's
        foreach (self::KNOWN as $code => $known) {
            if (isset($settings[$code])) {
                $this->Add($code, $known, $flags, $settings[$code]);
            }
        }
    }

    private function Add($code, $known, $flags, $options)
    {
        $this->languages[$code] = [
            "Code" => $code,
            "EnglishName" => $known[0],
            "Name" => $known[1],
            "Flag" => $known[2],
            "FlagUrl" => rtrim($flags, "/") . "/" . $known[2] . ".svg",
            "Experimental" => $options["experimental"] ?? false,
            "Hidden" => $options["hidden"] ?? false,
        ];
    }

    function All()
    {
        return array_values($this->languages);
    }

    function Has($code)
    {
        return is_string($code) && isset($this->languages[$code]);
    }

    // best language for a browser tag like pt-PT or zh-CN, null if nothing is close
    function Match($tag)
    {
        $tag = str_replace("-", "_", trim($tag));
        $codes = [];
        foreach ($this->languages as $code => $language) {
            if (!$language["Hidden"] && !$language["Experimental"]) {
                $codes[] = $code;
            }
        }

        foreach ($codes as $code) {
            if (strcasecmp($code, $tag) == 0) {
                return $code;
            }
        }

        $primary = strtolower(explode("_", $tag)[0]);
        if (isset(self::ALIASES[$primary]) && in_array(self::ALIASES[$primary], $codes)) {
            return self::ALIASES[$primary];
        }

        // traditional chinese readers shouldn't land on simplified
        if (preg_match('/^zh_(hant|tw|hk|mo)/i', $tag)) {
            if (in_array("zh_Hant", $codes)) {
                return "zh_Hant";
            }
            return null;
        }

        // es-419, es-AR, es-CO... are latin american spanish, plain es and es-ES stay on spain
        if ($primary == "es" && strcasecmp($tag, "es") != 0 && strcasecmp($tag, "es_ES") != 0) {
            if (in_array("es_MX", $codes)) {
                return "es_MX";
            }
        }

        foreach ($codes as $code) {
            if (strtolower($code) == $primary) {
                return $code;
            }
        }

        // pt is pt_BR, zh is zh_Hans
        foreach ($codes as $code) {
            if (strtolower(explode("_", $code)[0]) == $primary) {
                return $code;
            }
        }
        return null;
    }
}
