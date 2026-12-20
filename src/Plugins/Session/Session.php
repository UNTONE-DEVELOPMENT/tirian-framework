<?php

namespace Tirian\Plugins\Session;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Database\Connection;
use Tirian\Plugin;
use Tirian\Registries\Migrations;
use Tirian\Registries\RouteExtensions;

// only the session, the app loads its own user from UserID()
// nothing touches the db or sends a cookie until something asks for it
class Session extends Plugin
{
    const RETURN_COOKIE = "last_path";

    private $loaded = false;
    private $row = null;
    private $blocked = false;
    private $bearer = false;

    function Register()
    {
        $this->Key("SESSION_COOKIE", "string", default: "session");
        $this->Key("SESSION_LIFETIME", "int", default: 2592000);

        $this->AddRoot(RouteExtensions::class, __DIR__ . "/RouteExtensions", "Tirian\\Plugins\\Session\\RouteExtensions");
        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        Migrations::OwnTables(["System_Sessions"]);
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
        return (int)$row["UserID"];
    }

    // logs a user in, the old key is dropped so it can't be reused
    static function Login($id)
    {
        self::Instance()->StartFor($id);
    }

    static function Logout()
    {
        self::Instance()->Finish();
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

    // remembers where to send the visitor after logging in, the current page by default
    static function RememberPath($path = null)
    {
        if ($path === null) {
            $path = $_SERVER['REQUEST_URI'] ?? "/";
        }
        $path = self::SafePath($path);
        if ($path === null) {
            return;
        }
        self::Instance()->SendCookie(self::RETURN_COOKIE, $path, time() + 600);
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
        if (!preg_match('#^/[A-Za-z0-9/_\-.~%?&=+@]*$#', $path)) {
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

    private function Row()
    {
        if ($this->blocked) {
            throw new RuntimeException("Session was used on a route marked noSession");
        }
        if ($this->loaded) {
            return $this->row;
        }
        $this->loaded = true;

        $key = $this->RawKey();
        if ($key === null) {
            return null;
        }

        $rows = Connection::execSelect(
            "SELECT UserID, Csrf FROM System_Sessions WHERE `Key` = ? AND Expires > ?",
            "ss",
            [hash("sha256", $key), date("Y-m-d H:i:s")]
        );
        if (count($rows) == 0) {
            if (!$this->bearer) {
                $this->SendCookie($this->CookieName(), "", time() - 3600);
            }
            return null;
        }
        $this->row = $rows[0];
        return $this->row;
    }

    // the raw key from the cookie, or from an Authorization: Bearer header for apps
    private function RawKey()
    {
        $this->bearer = false;
        $key = $_COOKIE[$this->CookieName()] ?? "";

        if ($key == "") {
            $header = $_SERVER['HTTP_AUTHORIZATION'] ?? "";
            if (preg_match('/^Bearer\s+(\S+)$/', $header, $match)) {
                $key = $match[1];
                $this->bearer = true;
            }
        }

        if (!is_string($key) || !preg_match('/^[0-9a-f]{64}$/', $key)) {
            $this->bearer = false;
            return null;
        }
        return $key;
    }

    private function StartFor($id)
    {
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            throw new RuntimeException("Session::Login needs a numeric user id");
        }

        $old = $this->RawKey();
        if ($old !== null) {
            Connection::execOperation("DELETE FROM System_Sessions WHERE `Key` = ?", "s", [hash("sha256", $old)]);
        }

        $key = bin2hex(random_bytes(32));
        $csrf = bin2hex(random_bytes(32));
        $expires = time() + FrameworkConfig::Get("SESSION_LIFETIME");

        Connection::insert("System_Sessions", [
            "Key" => hash("sha256", $key),
            "UserID" => (int)$id,
            "Csrf" => $csrf,
            "Date" => date("Y-m-d H:i:s"),
            "Expires" => date("Y-m-d H:i:s", $expires),
            "IP" => substr($_SERVER['REMOTE_ADDR'] ?? "", 0, 45),
            "UserAgent" => substr($_SERVER['HTTP_USER_AGENT'] ?? "", 0, 255),
        ]);

        $this->SendCookie($this->CookieName(), $key, $expires);
        $this->loaded = true;
        $this->bearer = false;
        $this->row = ["UserID" => (int)$id, "Csrf" => $csrf];

        // cleaning up now and then is enough
        if (random_int(1, 100) == 1) {
            Connection::execOperation("DELETE FROM System_Sessions WHERE Expires < ?", "s", [date("Y-m-d H:i:s")]);
        }
    }

    private function Finish()
    {
        $key = $this->RawKey();
        if ($key !== null) {
            Connection::execOperation("DELETE FROM System_Sessions WHERE `Key` = ?", "s", [hash("sha256", $key)]);
        }
        if (isset($_COOKIE[$this->CookieName()])) {
            $this->SendCookie($this->CookieName(), "", time() - 3600);
        }
        $this->loaded = true;
        $this->bearer = false;
        $this->row = null;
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
