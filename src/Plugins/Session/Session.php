<?php

namespace Tirian\Plugins\Session;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Plugin;
use Tirian\Plugins\Session\DataControllers\TirianSessions;
use Tirian\Plugins\UntoneLogin\UntoneLogin;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Migrations;
use Tirian\Registries\RouteExtensions;
use Tirian\Utils\Utils;

// only the session, the app loads its own user from UserID()
// nothing touches the db or sends a cookie until something asks for it
class Session extends Plugin
{
    const RETURN_COOKIE = "last_path";

    private $loaded = false;
    // every account logged in on this browser, the active one first
    private $sessions = [];
    private $blocked = false;
    private $bearer = false;
    // the cookie came from read_cookie and has to be rewritten
    private $oldCookie = false;

    function Register()
    {
        if (!is_int($this->MaxAccounts()) || $this->MaxAccounts() < 1) {
            throw new RuntimeException("Session option 'max_accounts' has to be a number, 1 or more");
        }
        if ($this->Option("read_cookie") !== null && !is_callable($this->Option("read_cookie"))) {
            throw new RuntimeException("Session option 'read_cookie' has to be a callable like [\\App\\OldCookie::class, 'Read']");
        }
        if ($this->Option("can_use") !== null && !is_callable($this->Option("can_use"))) {
            throw new RuntimeException("Session option 'can_use' has to be a callable like [\\App\\Auth::class, 'CanUse']");
        }

        $this->Key("SESSION_COOKIE", "string", default: "session");
        $this->Key("SESSION_LIFETIME", "int", default: 2592000);

        $this->AddRoot(RouteExtensions::class, __DIR__ . "/RouteExtensions", "Tirian\\Plugins\\Session\\RouteExtensions");
        $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\Session\\DataControllers");
        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        Migrations::OwnTables(["Tirian_Sessions"]);
    }

    static function LoggedIn()
    {
        return self::UserID() !== null;
    }

    // null when logged out
    static function UserID()
    {
        $row = self::Instance()->Row();
        if ($row === null) {
            return null;
        }
        return (int)$row["User_ID"];
    }

    // logs a user in and makes them the active account, their old key is dropped so it can't be reused
    static function Login($id)
    {
        self::Instance()->StartFor($id);
    }

    // logs out the active account, the next one becomes active if there is one
    static function Logout()
    {
        $id = self::UserID();
        if ($id !== null) {
            self::Instance()->Finish($id);
        }
    }

    // logs out one account of this browser
    static function LogoutAccount($id)
    {
        self::Instance()->Finish((int)$id);
    }

    // logs out every account of this browser
    static function LogoutAll()
    {
        self::Instance()->Finish();
    }

    // user ids logged in on this browser, sorted so switching doesn't move them around
    static function Accounts()
    {
        $plugin = self::Instance();
        $plugin->Load();

        $ids = [];
        foreach ($plugin->sessions as $session) {
            $ids[] = (int)$session["User_ID"];
        }
        sort($ids);
        return $ids;
    }

    static function MaxAccountCount()
    {
        return self::Instance()->MaxAccounts();
    }

    // whether this user, or anyone new without an id, still fits next to the accounts logged in here
    static function CanAddAccount($id = null)
    {
        $plugin = self::Instance();
        $plugin->Load();
        return $plugin->HasRoomFor($id);
    }

    // makes another account the active one, false when it isn't logged in here
    static function SwitchTo($id)
    {
        return self::Instance()->Activate($id);
    }

    // the session of sessions, one id shared by every account on this browser. made the first time something asks
    // null when logged out, or with a bearer token
    static function Sos()
    {
        $plugin = self::Instance();
        if ($plugin->Row() === null || $plugin->bearer) {
            return null;
        }

        $keys = array_column($plugin->sessions, "Key");
        $sos = TirianSessions::GetSos($keys);
        if ($sos === null) {
            $sos = bin2hex(random_bytes(32));
        }
        TirianSessions::SetSos($keys, $sos);
        return $sos;
    }

    // user ids still logged in on the browser a Sos() came from, asking counts as using them
    static function SosAccounts($sos)
    {
        $plugin = self::Instance();
        $expires = time() + FrameworkConfig::Get("SESSION_LIFETIME");

        $ids = [];
        foreach (TirianSessions::ForSos($sos) as $row) {
            if (!$plugin->CanUse($row["User_ID"])) {
                continue;
            }
            if (strtotime($row["Expires"]) < $expires - 86400) {
                TirianSessions::SetExpires($row["Key"], $expires);
            }
            $ids[] = (int)$row["User_ID"];
        }
        sort($ids);
        return $ids;
    }

    // everywhere the active user is logged in: ID, IP, User_Agent, Date, Last_Used, Current
    static function Devices()
    {
        $row = self::Instance()->Row();
        if ($row === null) {
            return [];
        }

        $devices = TirianSessions::ForUser((int)$row["User_ID"]);
        foreach ($devices as $index => $device) {
            $devices[$index]["Current"] = $device["ID"] == $row["Key"];
        }
        return $devices;
    }

    // logs the active user out somewhere else, takes an ID from Devices(). false for the session in use
    static function RevokeDevice($id)
    {
        $row = self::Instance()->Row();
        if ($row === null || $id === $row["Key"]) {
            return false;
        }
        TirianSessions::DeleteFor((int)$row["User_ID"], (string)$id);
        return true;
    }

    // empty when there is no session
    static function CsrfToken()
    {
        $row = self::Instance()->Row();
        if ($row === null) {
            return "";
        }
        return $row["Csrf"];
    }

    // logged in with an Authorization header instead of the cookie, csrf doesn't apply
    static function ViaBearer()
    {
        $plugin = self::Instance();
        $plugin->Row();
        return $plugin->bearer;
    }

    // for the csrf meta tag, empty on noSession routes instead of throwing
    static function MetaToken()
    {
        if (!self::IsEnabled()) {
            return "";
        }
        if (self::Instance()->blocked) {
            return "";
        }
        return self::CsrfToken();
    }

    // used by the noSession route extension
    static function Block()
    {
        self::Instance()->blocked = true;
    }

    static function IsBlocked()
    {
        return self::Instance()->blocked;
    }

    // remembers where to send the visitor after logging in, the current page by default
    // 0 seconds is until the browser closes
    static function RememberPath($path = null, $seconds = 600)
    {
        if ($path === null) {
            $path = $_SERVER['REQUEST_URI'] ?? "/";
        }
        $path = self::SafePath($path);
        if ($path === null) {
            return;
        }
        $expires = 0;
        if ($seconds > 0) {
            $expires = time() + $seconds;
        }
        self::Instance()->SendCookie(self::RETURN_COOKIE, $path, $expires);
    }

    // the remembered path, forgotten once read
    static function ReturnPath($default = "/")
    {
        $path = self::SafePath($_COOKIE[self::RETURN_COOKIE] ?? "");
        if (isset($_COOKIE[self::RETURN_COOKIE])) {
            self::Instance()->SendCookie(self::RETURN_COOKIE, "", time() - 3600);
        }
        if ($path === null) {
            return $default;
        }
        return $path;
    }

    // only local paths made of plain url characters, never the login pages themselves
    static function SafePath($path)
    {
        if (!is_string($path)) {
            return null;
        }
        if (!preg_match('#^/[A-Za-z0-9/_\-.~%?&=+@:,;!$*()|{}[\]^\']*$#D', $path)) {
            return null;
        }
        if (str_starts_with($path, "//")) {
            return null;
        }

        $onlyPath = parse_url($path, PHP_URL_PATH);
        if (in_array($onlyPath, ["/login", "/oauth", "/logout"])) {
            return null;
        }
        return $path;
    }

    private function CookieName()
    {
        return FrameworkConfig::Get("SESSION_COOKIE");
    }

    // the active account's session
    private function Row()
    {
        $this->Load();
        return $this->sessions[0] ?? null;
    }

    private function Load()
    {
        if ($this->blocked) {
            throw new RuntimeException("Session was used on a route marked noSession");
        }
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;

        $keys = $this->RawKeys();
        if (count($keys) == 0) {
            return;
        }

        $hashes = [];
        foreach ($keys as $key) {
            $hashes[] = hash("sha256", $key);
        }
        $rows = TirianSessions::ForKeys($hashes);

        // the cookie's order matters, the first one is the active account
        foreach ($keys as $index => $key) {
            foreach ($rows as $row) {
                if ($row["Key"] == $hashes[$index] && $this->CanUse($row["User_ID"])) {
                    $row["Raw_Key"] = $key;
                    $this->sessions[] = $row;
                }
            }
        }

        if (!$this->bearer && (count($this->sessions) != count($keys) || $this->oldCookie)) {
            $this->WriteCookie();
        }
        if (count($this->sessions) > 0) {
            $this->Touch();
        }
    }

    // the site can say no to someone who's logged in already, like when they get banned
    private function CanUse($userId)
    {
        // logged out on untone, apps have their own session
        if (UntoneLogin::IsEnabled() && !$this->bearer && !UntoneLogin::HasUser((int)$userId)) {
            return false;
        }
        if ($this->Option("can_use") === null) {
            return true;
        }
        return call_user_func($this->Option("can_use"), (int)$userId) === true;
    }

    private function MaxAccounts()
    {
        return $this->Option("max_accounts", 1);
    }

    private function IsKey($key)
    {
        return is_string($key) && preg_match('/^[0-9A-Za-z]{64}$/D', $key) === 1;
    }

    // the raw keys from the cookie, or one from an Authorization: Bearer header for apps
    private function RawKeys()
    {
        $this->bearer = false;
        $cookie = $_COOKIE[$this->CookieName()] ?? "";

        if ($cookie == "") {
            $header = $_SERVER['HTTP_AUTHORIZATION'] ?? "";
            if (preg_match('/^Bearer\s+(\S+)$/', $header, $match) && $this->IsKey($match[1])) {
                // a browser's key would skip asking untone this way. those are hex, apps' aren't
                if (UntoneLogin::IsEnabled() && ctype_xdigit($match[1])) {
                    return [];
                }
                $this->bearer = true;
                return [$match[1]];
            }
            return [];
        }
        if (!is_string($cookie)) {
            return [];
        }

        $keys = $this->ValidKeys(explode(".", $cookie));
        if (count($keys) == 0 && $this->Option("read_cookie") !== null) {
            $keys = $this->ValidKeys(call_user_func($this->Option("read_cookie"), $cookie));
            $this->oldCookie = count($keys) > 0;
        }
        return array_slice($keys, 0, $this->MaxAccounts());
    }

    private function ValidKeys($keys)
    {
        $valid = [];
        foreach ($keys as $key) {
            if ($this->IsKey($key) && !in_array($key, $valid)) {
                $valid[] = $key;
            }
        }
        return $valid;
    }

    // keeps the active session's info fresh, and sessions that get used never run out
    private function Touch()
    {
        $active = $this->sessions[0];
        $now = time();

        // every few minutes is enough, this shouldn't write on every request
        if ($active["Last_Used"] === null || strtotime($active["Last_Used"]) < $now - 300) {
            TirianSessions::SetLastUsed($active["Key"], $now, $this->IP(), $this->UserAgent());
        }

        $expires = $now + FrameworkConfig::Get("SESSION_LIFETIME");
        if (strtotime($active["Expires"]) > $expires - 86400 || headers_sent()) {
            return;
        }
        foreach ($this->sessions as $session) {
            TirianSessions::SetExpires($session["Key"], $expires);
        }
        if (!$this->bearer) {
            $this->WriteCookie();
        }
    }

    private function IP()
    {
        return substr(Utils::ClientIP(), 0, 45);
    }

    private function UserAgent()
    {
        return mb_substr(mb_scrub($_SERVER['HTTP_USER_AGENT'] ?? "", "UTF-8"), 0, 255);
    }

    private function StartFor($id)
    {
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            throw new RuntimeException("Session::Login needs a numeric user id");
        }
        $this->Load();
        if (!$this->HasRoomFor($id)) {
            throw new RuntimeException("Already logged into " . $this->MaxAccounts() . " accounts, check Session::CanAddAccount() first");
        }

        // before the old session is gone, it might be the only one that knows
        $sos = null;
        if ($this->MaxAccounts() > 1 && !$this->bearer && count($this->sessions) > 0) {
            $sos = TirianSessions::GetSos(array_column($this->sessions, "Key"));
        }

        // the same account logging in again replaces its old session, so does anyone when there's only one
        $others = [];
        foreach ($this->sessions as $session) {
            if ($this->MaxAccounts() == 1 || $this->bearer || (int)$session["User_ID"] == (int)$id) {
                TirianSessions::Delete($session["Key"]);
                continue;
            }
            $others[] = $session;
        }

        $key = bin2hex(random_bytes(32));
        $now = date("Y-m-d H:i:s");
        $row = [
            "Key" => hash("sha256", $key),
            "User_ID" => (int)$id,
            "Csrf" => bin2hex(random_bytes(32)),
            "Date" => $now,
            "Expires" => date("Y-m-d H:i:s", time() + FrameworkConfig::Get("SESSION_LIFETIME")),
            "Last_Used" => $now,
            "IP" => $this->IP(),
            "User_Agent" => $this->UserAgent(),
        ];
        TirianSessions::Create($row);
        if ($sos !== null) {
            TirianSessions::SetSos([$row["Key"]], $sos);
        }

        $row["Raw_Key"] = $key;
        $this->sessions = array_merge([$row], $others);
        $this->bearer = false;
        $this->WriteCookie();

        // cleaning up now and then is enough
        if (random_int(1, 100) == 1) {
            TirianSessions::DeleteExpired();
        }
    }

    private function HasRoomFor($id)
    {
        if ($this->MaxAccounts() == 1 || $this->bearer) {
            return true;
        }
        foreach ($this->sessions as $session) {
            if ($id !== null && (int)$session["User_ID"] == (int)$id) {
                return true;
            }
        }
        return count($this->sessions) < $this->MaxAccounts();
    }

    // logs out one account of this browser, or all of them when no id is given
    private function Finish($id = null)
    {
        $this->Load();

        $left = [];
        foreach ($this->sessions as $session) {
            if ($id === null || (int)$session["User_ID"] == (int)$id) {
                TirianSessions::Delete($session["Key"]);
                continue;
            }
            $left[] = $session;
        }
        $this->sessions = $left;

        if (!$this->bearer && isset($_COOKIE[$this->CookieName()])) {
            $this->WriteCookie();
        }
    }

    private function Activate($id)
    {
        $this->Load();

        foreach ($this->sessions as $index => $session) {
            if ((int)$session["User_ID"] != (int)$id) {
                continue;
            }
            if ($index == 0) {
                return true;
            }
            array_splice($this->sessions, $index, 1);
            array_unshift($this->sessions, $session);
            $this->WriteCookie();
            $this->Touch();
            return true;
        }
        return false;
    }

    // every account's key, the active one first
    private function WriteCookie()
    {
        if (count($this->sessions) == 0) {
            $this->SendCookie($this->CookieName(), "", time() - 3600);
            return;
        }

        $keys = [];
        foreach ($this->sessions as $session) {
            $keys[] = $session["Raw_Key"];
        }
        $this->SendCookie($this->CookieName(), implode(".", $keys), time() + FrameworkConfig::Get("SESSION_LIFETIME"));
    }

    private function SendCookie($name, $value, $expires)
    {
        if (PHP_SAPI == "cli") {
            return;
        }
        if (headers_sent($file, $line)) {
            throw new RuntimeException("Cannot set the $name cookie, output already started in $file:$line");
        }

        setcookie($name, $value, [
            "expires" => $expires,
            "path" => "/",
            "secure" => $this->IsHttps(),
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        if ($value == "") {
            unset($_COOKIE[$name]);
            return;
        }
        $_COOKIE[$name] = $value;
    }

    private function IsHttps()
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != "off") {
            return true;
        }
        if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? "") == "https") {
            return true;
        }
        return str_starts_with(FrameworkConfig::Get("URL"), "https://");
    }
}
