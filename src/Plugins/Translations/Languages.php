<?php

namespace Tirian\Plugins\Translations;

use RuntimeException;

// the languages a site turned on
class Languages
{
    const DEBUG = "debug";

    // code => english name, own name, flag. the code is also the po file's name, and the same as weblate's
    const KNOWN = [
        "ab" => ["Abkhaz", "Аԥсшәа", "ge"],
        "af" => ["Afrikaans", "Afrikaans", "za"],
        "ak" => ["Akan", "Akan", "gh"],
        "sq" => ["Albanian", "Shqip", "al"],
        "am" => ["Amharic", "አማርኛ", "et"],
        "ar" => ["Arabic", "العربية", "arab"],
        "arz" => ["Arabic (Egyptian)", "مصرى", "eg"],
        "an" => ["Aragonese", "Aragonés", "es"],
        "hy" => ["Armenian", "Հայերեն", "am"],
        "as" => ["Assamese", "অসমীয়া", "in"],
        "ast" => ["Asturian", "Asturianu", "es"],
        "ay" => ["Aymara", "Aymar aru", "bo"],
        "az" => ["Azerbaijani", "Azərbaycanca", "az"],
        "azb" => ["Azerbaijani (Southern)", "تۆرکجه", "ir"],
        "ban" => ["Balinese", "Basa Bali", "id"],
        "bm" => ["Bambara", "Bamanankan", "ml"],
        "ba" => ["Bashkir", "Башҡортса", "ru"],
        "eu" => ["Basque", "Euskara", "es-pv"],
        "bar" => ["Bavarian", "Boarisch", "de"],
        "be" => ["Belarusian", "Беларуская", "by"],
        "be_Latn" => ["Belarusian (Latin)", "Biełaruskaja", "by"],
        "bn" => ["Bengali", "বাংলা", "bd"],
        "bho" => ["Bhojpuri", "भोजपुरी", "in"],
        "bi" => ["Bislama", "Bislama", "vu"],
        "brx" => ["Bodo", "बर’", "in"],
        "bs" => ["Bosnian", "Bosanski", "ba"],
        "br" => ["Breton", "Brezhoneg", "fr"],
        "bg" => ["Bulgarian", "Български", "bg"],
        "my" => ["Burmese", "မြန်မာ", "mm"],
        "yue_Hant" => ["Cantonese", "粵語", "hk"],
        "ca" => ["Catalan", "Català", "es-ct"],
        "ceb" => ["Cebuano", "Cebuano", "ph"],
        "ch" => ["Chamorro", "Chamoru", "gu"],
        "ce" => ["Chechen", "Нохчийн", "ru"],
        "chr" => ["Cherokee", "ᏣᎳᎩ", "us"],
        "hne" => ["Chhattisgarhi", "छत्तीसगढ़ी", "in"],
        "ny" => ["Chichewa", "Chichewa", "mw"],
        "lzh" => ["Chinese (Literary)", "文言", "cn"],
        "zh_Hans" => ["Chinese (Simplified)", "简体中文", "cn"],
        "zh_Hant" => ["Chinese (Traditional)", "繁體中文", "tw"],
        "cv" => ["Chuvash", "Чӑвашла", "ru"],
        "kw" => ["Cornish", "Kernewek", "gb"],
        "co" => ["Corsican", "Corsu", "fr"],
        "crh" => ["Crimean Tatar", "Qırımtatarca", "ua"],
        "hr" => ["Croatian", "Hrvatski", "hr"],
        "cs" => ["Czech", "Čeština", "cz"],
        "da" => ["Danish", "Dansk", "dk"],
        "dv" => ["Dhivehi", "ދިވެހި", "mv"],
        "doi" => ["Dogri", "डोगरी", "in"],
        "nl" => ["Dutch", "Nederlands", "nl"],
        "nl_BE" => ["Dutch (Belgium)", "Nederlands (België)", "be"],
        "dz" => ["Dzongkha", "རྫོང་ཁ", "bt"],
        "en_AU" => ["English (Australia)", "English (Australia)", "au"],
        "en_CA" => ["English (Canada)", "English (Canada)", "ca"],
        "en_IN" => ["English (India)", "English (India)", "in"],
        "en_IE" => ["English (Ireland)", "English (Ireland)", "ie"],
        "en_NZ" => ["English (New Zealand)", "English (New Zealand)", "nz"],
        "ang" => ["English (Old)", "Ænglisc", "gb-eng"],
        "en_GB" => ["English (United Kingdom)", "English (United Kingdom)", "gb"],
        "en_US" => ["English (United States)", "English (United States)", "us"],
        "myv" => ["Erzya", "Эрзянь", "ru"],
        "eo" => ["Esperanto", "Esperanto", "eo"],
        "et" => ["Estonian", "Eesti", "ee"],
        "ee" => ["Ewe", "Eʋegbe", "gh"],
        "ext" => ["Extremaduran", "Estremeñu", "es"],
        "fo" => ["Faroese", "Føroyskt", "fo"],
        "fj" => ["Fijian", "Vosa Vakaviti", "fj"],
        "fil" => ["Filipino", "Filipino", "ph"],
        "fi" => ["Finnish", "Suomi", "fi"],
        "vls" => ["Flemish (West)", "West-Vlams", "be"],
        "frp" => ["Franco-Provençal", "Arpetan", "fr"],
        "fr" => ["French", "Français", "fr"],
        "fr_BE" => ["French (Belgium)", "Français (Belgique)", "be"],
        "fr_CA" => ["French (Canada)", "Français (Canada)", "ca"],
        "fr_CH" => ["French (Switzerland)", "Français (Suisse)", "ch"],
        "fy" => ["Frisian", "Frysk", "nl"],
        "frr" => ["Frisian (Northern)", "Nordfriisk", "de"],
        "fur" => ["Friulian", "Furlan", "it"],
        "ff" => ["Fulah", "Pulaar", "sn"],
        "gl" => ["Galician", "Galego", "es-ga"],
        "ka" => ["Georgian", "ქართული", "ge"],
        "de" => ["German", "Deutsch", "de"],
        "de_AT" => ["German (Austria)", "Deutsch (Österreich)", "at"],
        "de_CH" => ["German (Switzerland)", "Deutsch (Schweiz)", "ch"],
        "ki" => ["Gikuyu", "Gĩkũyũ", "ke"],
        "el" => ["Greek", "Ελληνικά", "gr"],
        "grc" => ["Greek (Ancient)", "Ἀρχαία ἑλληνική", "gr"],
        "kl" => ["Greenlandic", "Kalaallisut", "gl"],
        "gn" => ["Guarani", "Avañe'ẽ", "py"],
        "gu" => ["Gujarati", "ગુજરાતી", "in"],
        "ht" => ["Haitian Creole", "Kreyòl ayisyen", "ht"],
        "hak_Hant" => ["Hakka", "客家話", "tw"],
        "ha" => ["Hausa", "Hausa", "ng"],
        "haw" => ["Hawaiian", "ʻŌlelo Hawaiʻi", "us"],
        "he" => ["Hebrew", "עברית", "il"],
        "hil" => ["Hiligaynon", "Ilonggo", "ph"],
        "hi" => ["Hindi", "हिन्दी", "in"],
        "hu" => ["Hungarian", "Magyar", "hu"],
        "is" => ["Icelandic", "Íslenska", "is"],
        "io" => ["Ido", "Ido", "xx"],
        "ig" => ["Igbo", "Asụsụ Igbo", "ng"],
        "ilo" => ["Ilocano", "Ilokano", "ph"],
        "id" => ["Indonesian", "Bahasa Indonesia", "id"],
        "ia" => ["Interlingua", "Interlingua", "xx"],
        "ie" => ["Interlingue", "Interlingue", "xx"],
        "isv" => ["Interslavic", "Medžuslovjansky", "xx"],
        "iu" => ["Inuktitut", "ᐃᓄᒃᑎᑐᑦ", "ca"],
        "ga" => ["Irish", "Gaeilge", "ie"],
        "it" => ["Italian", "Italiano", "it"],
        "jam" => ["Jamaican Patois", "Patwa", "jm"],
        "ja" => ["Japanese", "日本語", "jp"],
        "jv" => ["Javanese", "Basa Jawa", "id"],
        "kea" => ["Kabuverdianu", "Kabuverdianu", "cv"],
        "kab" => ["Kabyle", "Taqbaylit", "dz"],
        "kn" => ["Kannada", "ಕನ್ನಡ", "in"],
        "pam" => ["Kapampangan", "Kapampangan", "ph"],
        "kaa" => ["Karakalpak", "Qaraqalpaqsha", "uz"],
        "ks" => ["Kashmiri", "کٲشُر", "in"],
        "csb" => ["Kashubian", "Kaszëbsczi", "pl"],
        "kk" => ["Kazakh", "Қазақша", "kz"],
        "km" => ["Khmer", "ខ្មែរ", "kh"],
        "rw" => ["Kinyarwanda", "Ikinyarwanda", "rw"],
        "rn" => ["Kirundi", "Ikirundi", "bi"],
        "tlh" => ["Klingon", "tlhIngan Hol", "xx"],
        "ksh" => ["Kölsch", "Kölsch", "de"],
        "kv" => ["Komi", "Коми", "ru"],
        "kok" => ["Konkani", "कोंकणी", "in"],
        "ko" => ["Korean", "한국어", "kr"],
        "ku" => ["Kurdish", "Kurdî", "iq"],
        "ckb" => ["Kurdish (Sorani)", "کوردیی ناوەندی", "iq"],
        "ky" => ["Kyrgyz", "Кыргызча", "kg"],
        "lld" => ["Ladin", "Ladin", "it"],
        "lad" => ["Ladino", "Ladino", "xx"],
        "lkt" => ["Lakota", "Lakȟótiyapi", "us"],
        "lo" => ["Lao", "ລາວ", "la"],
        "ltg" => ["Latgalian", "Latgaļu", "lv"],
        "la" => ["Latin", "Latina", "va"],
        "lv" => ["Latvian", "Latviešu", "lv"],
        "lij" => ["Ligurian", "Ligure", "it"],
        "li" => ["Limburgish", "Limburgs", "nl"],
        "ln" => ["Lingala", "Lingála", "cd"],
        "lfn" => ["Lingua Franca Nova", "Lingua Franca Nova", "xx"],
        "lt" => ["Lithuanian", "Lietuvių", "lt"],
        "jbo" => ["Lojban", "la .lojban.", "xx"],
        "lmo" => ["Lombard", "Lombard", "it"],
        "nds" => ["Low German", "Plattdüütsch", "de"],
        "lg" => ["Luganda", "Luganda", "ug"],
        "luo" => ["Luo", "Dholuo", "ke"],
        "lb" => ["Luxembourgish", "Lëtzebuergesch", "lu"],
        "mk" => ["Macedonian", "Македонски", "mk"],
        "mai" => ["Maithili", "मैथिली", "in"],
        "mg" => ["Malagasy", "Malagasy", "mg"],
        "ms" => ["Malay", "Bahasa Melayu", "my"],
        "ml" => ["Malayalam", "മലയാളം", "in"],
        "mt" => ["Maltese", "Malti", "mt"],
        "mni" => ["Manipuri", "মৈতৈলোন্", "in"],
        "gv" => ["Manx", "Gaelg", "im"],
        "mi" => ["Maori", "Te reo Māori", "nz"],
        "mr" => ["Marathi", "मराठी", "in"],
        "mhr" => ["Mari (Meadow)", "Олык марий", "ru"],
        "mh" => ["Marshallese", "Kajin M̧ajeļ", "mh"],
        "mfe" => ["Mauritian Creole", "Kreol morisien", "mu"],
        "min" => ["Minangkabau", "Baso Minangkabau", "id"],
        "mwl" => ["Mirandese", "Mirandés", "pt"],
        "lus" => ["Mizo", "Mizo ṭawng", "in"],
        "mn" => ["Mongolian", "Монгол", "mn"],
        "cnr" => ["Montenegrin", "Crnogorski", "me"],
        "nv" => ["Navajo", "Diné bizaad", "us"],
        "nd" => ["Ndebele (Northern)", "isiNdebele", "zw"],
        "nr" => ["Ndebele (Southern)", "isiNdebele", "za"],
        "nap" => ["Neapolitan", "Napulitano", "it"],
        "ne" => ["Nepali", "नेपाली", "np"],
        "new" => ["Newari", "नेपाल भाषा", "np"],
        "pcm" => ["Nigerian Pidgin", "Naijá", "ng"],
        "nb_NO" => ["Norwegian", "Norsk", "no"],
        "nn" => ["Norwegian (Nynorsk)", "Norsk nynorsk", "no"],
        "oc" => ["Occitan", "Occitan", "fr"],
        "or" => ["Odia", "ଓଡ଼ିଆ", "in"],
        "om" => ["Oromo", "Afaan Oromoo", "et"],
        "os" => ["Ossetian", "Ирон", "ru"],
        "pap" => ["Papiamento", "Papiamentu", "cw"],
        "ps" => ["Pashto", "پښتو", "af"],
        "fa" => ["Persian", "فارسی", "ir"],
        "pms" => ["Piedmontese", "Piemontèis", "it"],
        "pl" => ["Polish", "Polski", "pl"],
        "pt" => ["Portuguese", "Português", "pt"],
        "pt_BR" => ["Portuguese (Brazil)", "Português (Brasil)", "br"],
        "pt_PT" => ["Portuguese (Portugal)", "Português (Portugal)", "pt"],
        "pa" => ["Punjabi", "ਪੰਜਾਬੀ", "in"],
        "pa_PK" => ["Punjabi (Pakistan)", "پنجابی", "pk"],
        "qu" => ["Quechua", "Runa Simi", "pe"],
        "ro" => ["Romanian", "Română", "ro"],
        "rm" => ["Romansh", "Rumantsch", "ch"],
        "ru" => ["Russian", "Русский", "ru"],
        "rue" => ["Rusyn", "Русиньскый", "sk"],
        "se" => ["Sami (Northern)", "Davvisámegiella", "no"],
        "sm" => ["Samoan", "Gagana Samoa", "ws"],
        "sg" => ["Sango", "Sängö", "cf"],
        "sa" => ["Sanskrit", "संस्कृतम्", "in"],
        "sat" => ["Santali", "ᱥᱟᱱᱛᱟᱲᱤ", "in"],
        "skr" => ["Saraiki", "سرائیکی", "pk"],
        "sc" => ["Sardinian", "Sardu", "it"],
        "sco" => ["Scots", "Scots", "gb-sct"],
        "gd" => ["Scottish Gaelic", "Gàidhlig", "gb-sct"],
        "sr" => ["Serbian", "Српски", "rs"],
        "sr_Latn" => ["Serbian (Latin)", "Srpski (latinica)", "rs"],
        "sn" => ["Shona", "chiShona", "zw"],
        "scn" => ["Sicilian", "Sicilianu", "it"],
        "szl" => ["Silesian", "Ślōnski", "pl"],
        "sd" => ["Sindhi", "سنڌي", "pk"],
        "si" => ["Sinhala", "සිංහල", "lk"],
        "sk" => ["Slovak", "Slovenčina", "sk"],
        "sl" => ["Slovenian", "Slovenščina", "si"],
        "so" => ["Somali", "Soomaali", "so"],
        "dsb" => ["Sorbian (Lower)", "Dolnoserbšćina", "de"],
        "hsb" => ["Sorbian (Upper)", "Hornjoserbšćina", "de"],
        "nso" => ["Sotho (Northern)", "Sesotho sa Leboa", "za"],
        "st" => ["Sotho (Southern)", "Sesotho", "ls"],
        "es" => ["Spanish", "Español", "es"],
        "es_AR" => ["Spanish (Argentina)", "Español (Argentina)", "ar"],
        "es_CL" => ["Spanish (Chile)", "Español (Chile)", "cl"],
        "es_CO" => ["Spanish (Colombia)", "Español (Colombia)", "co"],
        "es_419" => ["Spanish (Latin America)", "Español (Latinoamérica)", "un"],
        "es_MX" => ["Spanish (Mexico)", "Español (México)", "mx"],
        "es_PE" => ["Spanish (Peru)", "Español (Perú)", "pe"],
        "es_US" => ["Spanish (United States)", "Español (Estados Unidos)", "us"],
        "su" => ["Sundanese", "Basa Sunda", "id"],
        "sw" => ["Swahili", "Kiswahili", "tz"],
        "ss" => ["Swati", "siSwati", "sz"],
        "sv" => ["Swedish", "Svenska", "se"],
        "gsw" => ["Swiss German", "Schwiizertüütsch", "ch"],
        "ty" => ["Tahitian", "Reo Tahiti", "pf"],
        "tg" => ["Tajik", "Тоҷикӣ", "tj"],
        "zgh" => ["Tamazight (Moroccan)", "ⵜⴰⵎⴰⵣⵉⵖⵜ", "ma"],
        "ta" => ["Tamil", "தமிழ்", "in"],
        "tt" => ["Tatar", "Татарча", "ru"],
        "te" => ["Telugu", "తెలుగు", "in"],
        "tet" => ["Tetum", "Tetun", "tl"],
        "th" => ["Thai", "ไทย", "th"],
        "bo" => ["Tibetan", "བོད་སྐད་", "cn"],
        "ti" => ["Tigrinya", "ትግርኛ", "er"],
        "tpi" => ["Tok Pisin", "Tok Pisin", "pg"],
        "tok" => ["Toki Pona", "toki pona", "xx"],
        "to" => ["Tongan", "Lea fakatonga", "to"],
        "ts" => ["Tsonga", "Xitsonga", "za"],
        "tn" => ["Tswana", "Setswana", "bw"],
        "tcy" => ["Tulu", "ತುಳು", "in"],
        "tr" => ["Turkish", "Türkçe", "tr"],
        "tk" => ["Turkmen", "Türkmençe", "tm"],
        "tw" => ["Twi", "Twi", "gh"],
        "udm" => ["Udmurt", "Удмурт", "ru"],
        "uk" => ["Ukrainian", "Українська", "ua"],
        "ur" => ["Urdu", "اردو", "pk"],
        "ug" => ["Uyghur", "ئۇيغۇرچە", "cn"],
        "uz" => ["Uzbek", "Oʻzbekcha", "uz"],
        "ve" => ["Venda", "Tshivenḓa", "za"],
        "vec" => ["Venetian", "Vèneto", "it"],
        "vi" => ["Vietnamese", "Tiếng Việt", "vn"],
        "vo" => ["Volapük", "Volapük", "xx"],
        "vro" => ["Võro", "Võro", "ee"],
        "wa" => ["Walloon", "Walon", "be"],
        "war" => ["Waray", "Winaray", "ph"],
        "cy" => ["Welsh", "Cymraeg", "gb-wls"],
        "wo" => ["Wolof", "Wolof", "sn"],
        "wuu_Hans" => ["Wu Chinese", "吴语", "cn"],
        "xh" => ["Xhosa", "isiXhosa", "za"],
        "sah" => ["Yakut", "Саха тыла", "ru"],
        "yi" => ["Yiddish", "ייִדיש", "xx"],
        "yo" => ["Yoruba", "Yorùbá", "ng"],
        "zu" => ["Zulu", "isiZulu", "za"],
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

        // sr-Latn-RS is sr_Latn
        foreach ($codes as $code) {
            if (str_contains($code, "_") && stripos($tag, $code . "_") === 0) {
                return $code;
            }
        }

        $primary = strtolower(explode("_", $tag)[0]);
        // nn-NO is nn when the site has it
        if (isset(self::ALIASES[$primary]) && !in_array($primary, $codes) && in_array(self::ALIASES[$primary], $codes)) {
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
            foreach (["es_419", "es_MX"] as $code) {
                if (in_array($code, $codes)) {
                    return $code;
                }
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
