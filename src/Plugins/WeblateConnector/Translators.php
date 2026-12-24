<?php

namespace Tirian\Plugins\WeblateConnector;

use Tirian\Database\Connection;
use Tirian\Plugins\Translations\Translations;

// translators to credit, people get there by linking their weblate account (TirianWeblateLinks)
class Translators
{
    // strings someone needs in a language before they show up for it
    public static int $minimumStrings = 100;

    // translation changed, translation added, suggestion accepted
    private static array $actions = [2, 5, 7];

    // pulls new changes from the whole weblate project, every component
    public static function Sync(): int
    {
        $token = WeblateApi::Token();

        $path = "/api/projects/" . rawurlencode(WeblateApi::Project()) . "/changes/?page_size=1000";
        foreach (self::$actions as $action) {
            $path .= "&action=" . $action;
        }

        // only what's new since last time, first run gets everything
        $rows = Connection::execSelect("SELECT MAX(`Last_Change`) AS `Last` FROM `Tirian_Weblate_Contributions`", "", []);
        if (count($rows) > 0 && $rows[0]['Last'] !== null) {
            $path .= "&timestamp_after=" . rawurlencode(gmdate("Y-m-d\TH:i:s\Z", strtotime($rows[0]['Last'] . " UTC")));
        }

        $count = 0;

        while ($path !== null) {
            [$status, $response, $error] = WeblateApi::Request($path, $token);

            if ($response === false || $status !== 200) {
                throw new \Exception("weblate changes request failed ($status): " . $error);
            }

            $data = json_decode($response, true);

            foreach ($data["results"] as $change) {
                // author is who wrote it, so accepted suggestions go to whoever suggested them
                if ($change["author"] === null || $change["unit"] === null || $change["translation"] === null) continue;

                $username = self::UrlEnd($change["author"]);
                $language = self::UrlEnd($change["translation"]);

                // edits to the english source aren't translating
                if ($language === Translations::SOURCE) continue;

                // bulk state changes (marking as translated etc) keep the same text, that's not translating either
                if (($change["target"] ?? "") === ($change["old"] ?? "")) continue;

                Connection::execOperation(
                    "INSERT INTO `Tirian_Weblate_Contributions` (`Weblate_Username`, `Unit_ID`, `Language`, `Last_Change`) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE `Last_Change` = GREATEST(`Last_Change`, VALUES(`Last_Change`))",
                    "siss", [$username, (int)self::UrlEnd($change["unit"]), $language, gmdate("Y-m-d H:i:s", strtotime($change["timestamp"]))]);

                $count++;
            }

            $path = WeblateApi::NextPath($data["next"]);
        }

        return $count;
    }

    // linked translators grouped by language, most strings first
    // Name is null when the site doesn't know the user's name
    public static function Grouped(): array
    {
        $rows = Connection::execSelect(
            "SELECT `c`.`Language`, `l`.`User_ID`, `l`.`Weblate_Username`, COUNT(*) AS `Strings`
            FROM `Tirian_Weblate_Contributions` `c`
            JOIN `Tirian_Weblate_Links` `l` ON `l`.`Weblate_Username` = `c`.`Weblate_Username`
            GROUP BY `c`.`Language`, `l`.`User_ID`, `l`.`Weblate_Username`
            HAVING `Strings` >= ?
            ORDER BY `c`.`Language`, `Strings` DESC",
            "i", [self::$minimumStrings]);

        $names = [];
        if (count($rows) > 0) {
            $ids = array_values(array_unique(array_column($rows, 'User_ID')));
            $names = WeblateConnector::Provider()->Names($ids);
        }

        $languages = [];
        foreach ($rows as $row) {
            $row['Name'] = $names[$row['User_ID']] ?? null;
            $languages[$row['Language']][] = $row;
        }

        return $languages;
    }

    // last bit of a weblate api url, like the username in /api/users/name/
    private static function UrlEnd($url): string
    {
        return rawurldecode(basename(rtrim(parse_url($url, PHP_URL_PATH), "/")));
    }
}
