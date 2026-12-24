<?php

namespace Tirian\Plugins\WeblateConnector;

use Tirian\Config\FrameworkConfig;
use Tirian\Database\Connection;
use Tirian\Plugins\Translations\Translations;

class Units
{
    // weblate's source units into Tirian_Weblate_Units, so the translate page can go between lingui ids and weblate checksums
    // checksums are the same in every language, so english covers all of them
    public static function Sync(): int
    {
        $token = WeblateApi::Token();
        $component = (string)FrameworkConfig::Get("WEBLATE_COMPONENT");

        $path = "/api/translations/" . rawurlencode(WeblateApi::Project()) . "/" . rawurlencode($component) . "/" . Translations::SOURCE . "/units/?page_size=1000";
        $ids = [];

        while ($path !== null) {
            [$status, $response, $error] = WeblateApi::Request($path, $token);

            if ($response === false || $status !== 200) {
                throw new \Exception("weblate units request failed ($status): " . $error);
            }

            $data = json_decode($response, true);

            foreach ($data["results"] as $unit) {
                // id_hash doesn't survive json as a number, the checksum in web_url is the same thing as hex
                parse_str(parse_url($unit["web_url"], PHP_URL_QUERY) ?? "", $query);
                if (!isset($query["checksum"])) continue;

                $source = $unit["source"][0];
                $context = $unit["context"] ?? "";
                $id = Translations::Id($source, $context);

                Connection::execOperation(
                    "INSERT INTO `Tirian_Weblate_Units` (`Message_ID`, `Checksum`, `Source`, `Context`) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE `Checksum` = VALUES(`Checksum`), `Source` = VALUES(`Source`), `Context` = VALUES(`Context`)",
                    "ssss", [$id, $query["checksum"], $source, $context]);

                $ids[] = $id;
            }

            $path = WeblateApi::NextPath($data["next"]);
        }

        // strings that were removed from the source
        if (count($ids) > 0) {
            $placeholders = implode(", ", array_fill(0, count($ids), "?"));
            Connection::execOperation(
                "DELETE FROM `Tirian_Weblate_Units` WHERE `Message_ID` NOT IN ($placeholders)",
                str_repeat("s", count($ids)), $ids);
        }

        return count($ids);
    }
}
