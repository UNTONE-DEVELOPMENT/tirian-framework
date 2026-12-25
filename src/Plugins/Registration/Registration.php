<?php

namespace Tirian\Plugins\Registration;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Plugin;
use Tirian\Plugins\Registration\DataControllers\TirianUserRegistrations;
use Tirian\Plugins\Session\Session;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Migrations;
use Tirian\ViewStop;

// remembers who someone is between logging in for the first time and having an account
// the page where they finish it is the site's own, and so is creating the user
class Registration extends Plugin
{
    const COOKIE = "registration";
    const LIFETIME = 3600;

    // false until something asks for it
    private $row = false;

    function Register()
    {
        if (!Session::IsEnabled()) {
            throw new RuntimeException("Registration needs the Session plugin, enable Session before it");
        }
        if (!is_string($this->Path()) || !str_starts_with($this->Path(), "/")) {
            throw new RuntimeException("Registration option 'path' has to be a path on this site, like /register");
        }
        if (!is_array($this->Option("allowed", []))) {
            throw new RuntimeException("Registration option 'allowed' has to be a list of paths, like ['/terms', '/privacy']");
        }

        $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\Registration\\DataControllers");
        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        Migrations::OwnTables(["Tirian_User_Registrations"]);
    }

    // for on_login, return what this gives you and they end up on the register page
    static function Start($id, $username)
    {
        $plugin = self::Instance();
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            throw new RuntimeException("Registration::Start needs a numeric user id");
        }

        $token = bin2hex(random_bytes(32));
        $expires = time() + self::LIFETIME;
        TirianUserRegistrations::DeleteExpired();
        TirianUserRegistrations::Create((int)$id, (string)$username, hash("sha256", $token), $expires);

        $plugin->SendCookie($token, $expires);
        $plugin->row = false;
        return new ViewStop(302, $plugin->Path());
    }

    // User_ID, Username and Expires of whoever is signing up in this browser, null when nobody is
    static function Current()
    {
        $plugin = self::Instance();
        if ($plugin->row === false) {
            $plugin->row = null;
            $token = $plugin->Token();
            if ($token !== null) {
                $plugin->row = TirianUserRegistrations::Get(hash("sha256", $token));
            }
        }
        return $plugin->row;
    }

    // call it once the user exists. logs them in and returns the page they were on before all this
    static function Finish()
    {
        $row = self::Current();
        if ($row === null) {
            throw new RuntimeException("Nobody is signing up, check Registration::Current() first");
        }

        // always the id from the row, nothing the visitor sends decides who they are
        Session::Login($row["User_ID"]);
        self::Cancel();
        return Session::ReturnPath("/");
    }

    // forgets about it without logging anyone in
    static function Cancel()
    {
        $plugin = self::Instance();
        $token = $plugin->Token();
        if ($token !== null) {
            TirianUserRegistrations::Delete(hash("sha256", $token));
        }
        if (isset($_COOKIE[self::COOKIE])) {
            $plugin->SendCookie("", time() - 3600);
        }
        $plugin->row = null;
    }

    // runs for every page that gets shown, going anywhere else ends it
    // true for pages that are part of signing up, nobody should be sent back to those later
    static function PageShown()
    {
        if (!self::IsEnabled()) {
            return false;
        }
        $plugin = self::Instance();

        $path = $plugin->Clean(parse_url($_SERVER['REQUEST_URI'] ?? "/", PHP_URL_PATH));
        if ($path == $plugin->Clean($plugin->Path())) {
            return true;
        }
        // no cookie, so the database and the session stay out of it
        if (!isset($_COOKIE[self::COOKIE])) {
            return false;
        }

        foreach ($plugin->Option("allowed", []) as $allowed) {
            if ($path == $plugin->Clean($allowed)) {
                return self::Current() !== null;
            }
        }

        if (!Session::LoggedIn()) {
            self::Cancel();
        }
        return false;
    }

    private function Path()
    {
        return $this->Option("path", "/register");
    }

    private function Clean($path)
    {
        return "/" . trim((string)$path, "/");
    }

    // what's in the cookie, null when it's missing or not one of ours
    private function Token()
    {
        $token = $_COOKIE[self::COOKIE] ?? "";
        if (!is_string($token) || !preg_match('/^[0-9a-f]{64}$/D', $token)) {
            return null;
        }
        return $token;
    }

    private function SendCookie($value, $expires)
    {
        $https = str_starts_with(FrameworkConfig::Get("URL"), "https://");
        setcookie(self::COOKIE, $value, [
            "expires" => $expires,
            "path" => "/",
            "secure" => $https,
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        if ($value == "") {
            unset($_COOKIE[self::COOKIE]);
            return;
        }
        $_COOKIE[self::COOKIE] = $value;
    }
}
