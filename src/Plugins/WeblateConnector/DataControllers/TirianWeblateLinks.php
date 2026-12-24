<?php

namespace Tirian\Plugins\WeblateConnector\DataControllers;

use Tirian\API\API;
use Tirian\API\DataController;
use Tirian\API\Response;
use Tirian\Database\Connection;
use Tirian\Permissions;
use Tirian\Plugins\Session\Session;
use Tirian\Plugins\WeblateConnector\WeblateApi;
use Tirian\Plugins\WeblateConnector\WeblateConnector;

// /api/tirian/weblate/link/...
// site users linking their weblate account so translators get credited
// the weblate side of this is in weblate-bridge.js
class TirianWeblateLinks extends DataController
{
    public static $path = "tirian/weblate/link";

    // called by the page
    const SITE_ROUTE = ['rateLimit' => [20, 60], 'sameOrigin', 'requireLogin', 'csrf'];
    // called by the bridge from weblate, the code is what says who this is
    const BRIDGE_ROUTE = ['cors' => ['*'], 'rateLimit' => [30, 60]];

    // how long a link code works for
    private static int $codeMinutes = 10;

    public static function Get($userId): ?string
    {
        $rows = Connection::execSelect("SELECT `Weblate_Username` FROM `Tirian_Weblate_Links` WHERE `User_ID` = ?", "i", [$userId]);
        if (count($rows) == 0) return null;
        return $rows[0]['Weblate_Username'];
    }

    // makes the code the settings popup sends to weblate
    #[API(path: 'start', route: self::SITE_ROUTE)]
    public function Start(): Response
    {
        if (!Session::LoggedIn()) return new Response(false, "Not logged in");
        // null when the site has no permissions at all
        if (Permissions::ForPage() !== null && !Permissions::Has("translations.link", true)) return new Response(false, "You can't do that");
        $userId = Session::UserID();

        // older codes for this user are useless now, expired ones too
        Connection::execOperation("DELETE FROM `Tirian_Weblate_Link_Codes` WHERE `User_ID` = ? OR `Created_At` < NOW() - INTERVAL ? MINUTE",
            "ii", [$userId, self::$codeMinutes]);

        $code = bin2hex(random_bytes(24));
        Connection::execOperation("INSERT INTO `Tirian_Weblate_Link_Codes` (`Code`, `User_ID`) VALUES (?, ?)",
            "si", [$code, $userId]);

        return new Response(true, "ok", [
            "Code" => $code,
            "Url" => WeblateConnector::Url() . "/accounts/profile/?tirian_link=" . $code,
        ]);
    }

    // who's linking, so the bridge can show both accounts before confirming
    #[API(path: 'info', route: self::BRIDGE_ROUTE)]
    public function Info(): Response
    {
        $code = $_POST['code'] ?? null;

        $userId = self::CodeUser($code);
        if ($userId === null) return new Response(false, self::Expired());

        $provider = WeblateConnector::Provider();
        $name = (string)$userId;
        $names = $provider->Names([$userId]);
        if (isset($names[$userId])) {
            $name = $names[$userId];
        }

        return new Response(true, "ok", [
            "ID" => $userId,
            "Name" => $name,
            "Avatar" => $provider->Avatar($userId),
        ]);
    }

    // the bridge sends the user's own weblate token, we only use it to find out who they are
    #[API(path: 'confirm', route: self::BRIDGE_ROUTE)]
    public function Confirm(): Response
    {
        $code = $_POST['code'] ?? null;
        $token = $_POST['token'] ?? null;
        $username = $_POST['username'] ?? null;

        $userId = self::CodeUser($code);
        if ($userId === null) return new Response(false, self::Expired());

        if (!is_string($token) || !preg_match('/^wlu_[A-Za-z0-9]+$/', $token)) {
            return new Response(false, "Couldn't find your Weblate API token");
        }

        $weblateUsername = self::TokenUsername($token, $username);
        if ($weblateUsername === null) return new Response(false, "Couldn't check your Weblate account");

        // codes are single use
        Connection::execOperation("DELETE FROM `Tirian_Weblate_Link_Codes` WHERE `Code` = ?", "s", [$code]);

        // one weblate account per site user and the other way round, linking again moves it
        Connection::execOperation("DELETE FROM `Tirian_Weblate_Links` WHERE `User_ID` = ? OR `Weblate_Username` = ?",
            "is", [$userId, $weblateUsername]);
        Connection::execOperation("INSERT INTO `Tirian_Weblate_Links` (`User_ID`, `Weblate_Username`) VALUES (?, ?)",
            "is", [$userId, $weblateUsername]);

        return new Response(true, "ok", ["Username" => $weblateUsername]);
    }

    #[API(path: 'unlink', route: self::SITE_ROUTE)]
    public function Unlink(): Response
    {
        if (!Session::LoggedIn()) return new Response(false, "Not logged in");
        $userId = Session::UserID();

        Connection::execOperation("DELETE FROM `Tirian_Weblate_Links` WHERE `User_ID` = ?", "i", [$userId]);

        return new Response(true, "ok");
    }

    // Tirian_Weblate_Contributions goes by weblate username, without the link it isn't theirs anymore
    public static function ScrubUser($userId): void
    {
        Connection::execOperation("DELETE FROM `Tirian_Weblate_Link_Codes` WHERE `User_ID` = ?", "i", [$userId]);
        Connection::execOperation("DELETE FROM `Tirian_Weblate_Links` WHERE `User_ID` = ?", "i", [$userId]);
    }

    private static function Expired(): string
    {
        return "This link has expired, start again from " . WeblateConnector::SiteName();
    }

    private static function CodeUser($code): ?int
    {
        if (!is_string($code) || $code === "") return null;

        $rows = Connection::execSelect("SELECT `User_ID` FROM `Tirian_Weblate_Link_Codes` WHERE `Code` = ? AND `Created_At` >= NOW() - INTERVAL ? MINUTE",
            "si", [$code, self::$codeMinutes]);
        if (count($rows) == 0) return null;
        return (int)$rows[0]['User_ID'];
    }

    // weblate has no "me" endpoint, but listing users only gives you yourself unless you're a weblate admin
    private static function TokenUsername($token, $hint): ?string
    {
        $users = self::WeblateRequest("/api/users/", $token);
        if ($users === null) return null;

        if ($users['count'] == 1) {
            return $users['results'][0]['username'];
        }

        // weblate admins see everyone, so go with the username the bridge read off their profile
        // they can already do anything on weblate, so this is fine
        if (!is_string($hint) || $hint === "") return null;
        $user = self::WeblateRequest("/api/users/" . rawurlencode($hint) . "/", $token);
        if ($user === null) return null;
        return $user['username'];
    }

    private static function WeblateRequest($path, $token): ?array
    {
        [$status, $response] = WeblateApi::Request($path, $token, null, 10);

        if ($response === false || $status !== 200) return null;
        return json_decode($response, true);
    }
}
