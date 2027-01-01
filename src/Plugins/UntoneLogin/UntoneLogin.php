<?php

namespace Tirian\Plugins\UntoneLogin;

use RuntimeException;
use Tirian\API\Response;
use Tirian\Config\FrameworkConfig;
use Tirian\Plugin;
use Tirian\Plugins\OauthLogin\OauthLogin;
use Tirian\Plugins\Session\Session;
use Tirian\Plugins\UntoneLogin\DataControllers\TirianUntoneLogins;
use Tirian\Registries\ApiRoutes;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Migrations;
use Tirian\Registries\Views;
use Tirian\ViewStop;

// utauth2, for our own sites. everyone else uses OauthLogin
// * /login goes to untone, which sends them straight back when they're logged in there
// * the token we get isn't for one account, it's for every account on that browser (a session of sessions)
// * we ask untone who's in it now and then, whoever isn't anymore is logged out here too
// the first utauth was the same thing with one account, written by a 14 year old. good idea back then too
class UntoneLogin extends Plugin
{
    public static $name = "untonelogin";
    public static $prefix = "OAUTH";

    const COOKIE = "untone_login";
    const STATE_COOKIE = "untone_state";
    // long enough to do some account managing before coming back
    const STATE_LIFETIME = 3600;
    // seconds between asking untone who's still logged in
    const CHECK_EVERY = 60;

    // false until something asks for it
    private $row = false;

    function Register()
    {
        if (!is_callable($this->Option("on_login"))) {
            throw new RuntimeException("UntoneLogin option 'on_login' has to be a callable like [\\App\\Auth::class, 'OnLogin']");
        }
        if ($this->Option("user_id") !== null && !is_callable($this->Option("user_id"))) {
            throw new RuntimeException("UntoneLogin option 'user_id' has to be a callable like [\\App\\Auth::class, 'UserID']");
        }
        if (!is_string($this->PickerPath()) || !str_starts_with($this->PickerPath(), "/")) {
            throw new RuntimeException("UntoneLogin option 'picker' has to be a path on this site, like /accounts");
        }
        if (!Session::IsEnabled()) {
            throw new RuntimeException("UntoneLogin needs the Session plugin, enable Session before it");
        }
        if (OauthLogin::IsEnabled()) {
            throw new RuntimeException("UntoneLogin replaces OauthLogin, only enable one of them");
        }

        $this->Key("OAUTH_CLIENT_ID", "string", required: true);
        $this->Key("OAUTH_CLIENT_SECRET", "string", required: true);
        $this->Key("OAUTH_UNTONE_URL", "string", required: true);

        $this->AddRoot(Views::class, __DIR__ . "/views");
        $this->AddRoot(ApiRoutes::class, __DIR__ . "/Api", "Tirian\\Plugins\\UntoneLogin\\Api");
        $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\UntoneLogin\\DataControllers");
        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        Migrations::OwnTables(["Tirian_Untone_Logins"]);
    }

    // every untone account on this browser: id, username, user_id (theirs on this site) and active
    static function Accounts()
    {
        $plugin = self::Instance();
        $row = $plugin->Row();
        if ($row === null) {
            return [];
        }

        $accounts = [];
        foreach ($row["Accounts"] as $account) {
            $userId = $plugin->UserIDFor($account);
            $accounts[] = [
                "id" => $account["id"],
                "username" => $account["username"],
                "user_id" => $userId,
                "active" => $userId !== null && $userId === Session::UserID(),
            ];
        }
        return $accounts;
    }

    // whether this user's untone account is still logged in. Session asks while it's loading, so don't use it here
    static function HasUser($userId)
    {
        $plugin = self::Instance();
        $row = $plugin->Row();
        if ($row === null) {
            return false;
        }
        foreach ($row["Accounts"] as $account) {
            if ($plugin->UserIDFor($account) === $userId) {
                return true;
            }
        }
        return false;
    }

    // logs into another account of this browser, takes an id from Accounts(). answers with where to go
    // that's $next, or the last opened page, which can be from another tab
    static function SwitchTo($id, $next = null)
    {
        $plugin = self::Instance();
        if ($next !== null) {
            Session::RememberPath($next);
        }

        $account = $plugin->FindAccount($id);
        if ($account === null) {
            return new Response(true, "ok", ["next" => "/login"]);
        }

        $stop = $plugin->LogInto($account);
        if ($stop->redirect === null) {
            throw $stop;
        }
        return new Response(true, "ok", ["next" => $stop->redirect]);
    }

    // runs for every page that gets shown, so logging in goes back to the last one
    static function RememberPage()
    {
        if (!self::IsEnabled()) {
            return;
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? "/", PHP_URL_PATH);
        if (rtrim((string)$path, "/") == rtrim(self::Instance()->PickerPath(), "/")) {
            return;
        }
        Session::RememberPath(null, 0);
    }

    // /login sends the visitor to untone
    // ?add logs into another account, ?manage=id is where they log out of one, ?register starts on the sign up page
    static function Login()
    {
        $plugin = self::Instance();

        // the state cookie has to live on the same host untone sends people back to
        $url = $plugin->SiteUrl();
        $parts = parse_url($url);
        $host = $parts["host"] ?? "";
        if (isset($parts["port"])) {
            $host = $host . ":" . $parts["port"];
        }
        if ($host != "" && ($_SERVER["HTTP_HOST"] ?? "") != $host) {
            $target = $url . "/login";
            if (($_SERVER["QUERY_STRING"] ?? "") != "") {
                $target = $target . "?" . $_SERVER["QUERY_STRING"];
            }
            throw new ViewStop(302, $target);
        }

        // /login?next=/somewhere wins over the last page
        if (isset($_GET["next"])) {
            Session::RememberPath($_GET["next"]);
        }

        $state = bin2hex(random_bytes(16));
        $query = [
            "client_id" => FrameworkConfig::Get("OAUTH_CLIENT_ID"),
            "redirect_uri" => $url . "/oauth",
            "response_type" => "code",
            "scope" => "utauth2",
        ];
        if (isset($_GET["add"])) {
            $query["add"] = 1;
            $state = $state . ".picked";
        } elseif (isset($_GET["manage"])) {
            $query["manage"] = (string)(int)$_GET["manage"];
            $state = $state . ".picked";
        } elseif (isset($_GET["register"])) {
            $query["register"] = 1;
        }
        $query["state"] = $state;

        $plugin->SendCookie(self::STATE_COOKIE, $state, time() + self::STATE_LIFETIME);
        throw new ViewStop(302, $plugin->UntoneUrl() . "/oauth/authorize?" . http_build_query($query));
    }

    // /oauth is where untone sends them back
    static function Callback()
    {
        $plugin = self::Instance();

        $expected = $_COOKIE[self::STATE_COOKIE] ?? "";
        $plugin->SendCookie(self::STATE_COOKIE, "", time() - 3600);

        $state = $_GET["state"] ?? "";
        if (!is_string($expected) || !is_string($state) || $expected == "" || !hash_equals($expected, $state)) {
            throw ViewStop::Message(400, "Login failed, the login session expired. Go to /login to try again");
        }
        if (isset($_GET["error"])) {
            throw ViewStop::Message(400, "Login was cancelled or refused by UNTONE");
        }
        $code = $_GET["code"] ?? "";
        if (!is_string($code) || $code == "") {
            throw ViewStop::Message(400, "Login failed, UNTONE did not send a code");
        }

        $answer = $plugin->Request("/api/utauth2/token", ["code" => $code], 15);
        if ($answer === null || !is_string($answer["token"] ?? null) || !is_array($answer["accounts"] ?? null) || count($answer["accounts"]) == 0) {
            throw ViewStop::Message(502, "Login failed, please try again later");
        }
        $plugin->Start($answer["token"], $answer["accounts"]);

        // they already chose one over there
        if (str_ends_with($state, ".picked")) {
            $account = $plugin->FindAccount($answer["account"] ?? "");
            if ($account !== null) {
                throw $plugin->LogInto($account);
            }
        }
        if (count($answer["accounts"]) == 1) {
            throw $plugin->LogInto($answer["accounts"][0]);
        }
        throw new ViewStop(302, $plugin->PickerPath());
    }

    // logging out happens on untone, so it counts for every site. apps only have the one session
    static function Logout()
    {
        self::Instance();
        if (Session::ViaBearer()) {
            Session::Logout();
            throw new ViewStop(302, "/");
        }
        if (!Session::LoggedIn()) {
            throw new ViewStop(302, "/");
        }
        foreach (self::Accounts() as $account) {
            if ($account["active"]) {
                throw new ViewStop(302, "/login?manage=" . $account["id"]);
            }
        }
        throw new ViewStop(302, "/login?manage=0");
    }

    private function PickerPath()
    {
        return $this->Option("picker", "/accounts");
    }

    private function SiteUrl()
    {
        $url = rtrim(FrameworkConfig::Get("URL"), "/");
        if ($url == "") {
            throw new RuntimeException("UntoneLogin needs URL set in .env to build the redirect uri");
        }
        return $url;
    }

    private function UntoneUrl()
    {
        return rtrim(FrameworkConfig::Get("OAUTH_UNTONE_URL"), "/");
    }

    // the user on this site an untone account belongs to, they're the same id unless the site says otherwise
    private function UserIDFor($account)
    {
        if ($this->Option("user_id") === null) {
            return (int)$account["id"];
        }
        $userId = call_user_func($this->Option("user_id"), $account["id"]);
        if ($userId === null) {
            return null;
        }
        return (int)$userId;
    }

    private function FindAccount($id)
    {
        $row = $this->Row();
        if ($row === null) {
            return null;
        }
        foreach ($row["Accounts"] as $account) {
            if ((string)$account["id"] === (string)$id) {
                return $account;
            }
        }
        return null;
    }

    // on_login gets the same thing as with OauthLogin, returns a ViewStop to throw
    private function LogInto($account)
    {
        $result = call_user_func($this->Option("on_login"), [
            "provider" => "untone",
            "id" => $account["id"],
            "username" => $account["username"],
            "avatar" => "",
            "raw" => $account,
        ]);

        if ($result instanceof ViewStop) {
            return $result;
        }
        if ($result instanceof Response) {
            return new ViewStop(200, null, $result->ReturnJson());
        }
        if ($result === null || $result === false) {
            return ViewStop::Message(500, "Login failed");
        }
        Session::Login($result);
        return new ViewStop(302, Session::ReturnPath("/"));
    }

    // a new login, replaces the one this browser had
    private function Start($token, $accounts)
    {
        $old = $this->CookieKey();
        if ($old !== null) {
            TirianUntoneLogins::Delete($old);
        }
        TirianUntoneLogins::DeleteExpired();

        $raw = bin2hex(random_bytes(32));
        $expires = time() + FrameworkConfig::Get("SESSION_LIFETIME");
        TirianUntoneLogins::Create(hash("sha256", $raw), $token, $accounts, $expires);
        $this->SendCookie(self::COOKIE, $raw, $expires);
        $this->row = false;
    }

    // the hash of what's in the cookie, null when it's missing or not one of ours
    private function CookieKey()
    {
        $raw = $_COOKIE[self::COOKIE] ?? "";
        if (!is_string($raw) || !preg_match('/^[0-9a-f]{64}$/D', $raw)) {
            return null;
        }
        return hash("sha256", $raw);
    }

    private function Row()
    {
        if ($this->row !== false) {
            return $this->row;
        }
        $this->row = null;

        $key = $this->CookieKey();
        if ($key === null) {
            return null;
        }
        $this->row = TirianUntoneLogins::Get($key);
        if ($this->row !== null && strtotime($this->row["Checked"]) <= time() - self::CHECK_EVERY) {
            $this->Check();
        }
        return $this->row;
    }

    private function Check()
    {
        $key = $this->row["Key"];
        // first, so other requests don't all ask too, and a broken untone isn't waited for on every page
        TirianUntoneLogins::SetChecked($key);

        $answer = $this->Request("/api/utauth2/accounts", ["token" => $this->row["Token"]], 3);
        // no answer isn't the same as nobody being logged in, untone being down shouldn't log everyone out
        if ($answer === null || !is_array($answer["accounts"] ?? null)) {
            return;
        }
        if (count($answer["accounts"]) == 0) {
            TirianUntoneLogins::Delete($key);
            $this->row = null;
            return;
        }
        if ($answer["accounts"] != $this->row["Accounts"]) {
            TirianUntoneLogins::SetAccounts($key, $answer["accounts"]);
            $this->row["Accounts"] = $answer["accounts"];
        }

        $expires = time() + FrameworkConfig::Get("SESSION_LIFETIME");
        if (strtotime($this->row["Expires"]) < $expires - 86400 && !headers_sent()) {
            TirianUntoneLogins::SetExpires($key, $expires);
            $this->SendCookie(self::COOKIE, $_COOKIE[self::COOKIE], $expires);
        }
    }

    // the decoded json, null when untone didn't give a proper answer
    private function Request($path, $post, $timeout)
    {
        $post["client_id"] = FrameworkConfig::Get("OAUTH_CLIENT_ID");
        $post["client_secret"] = FrameworkConfig::Get("OAUTH_CLIENT_SECRET");

        $curl = curl_init($this->UntoneUrl() . $path);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($curl, CURLOPT_HTTPHEADER, ["Accept: application/json"]);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        $data = null;
        if ($body !== false && $status == 200) {
            $data = json_decode($body, true);
        }
        if (!is_array($data)) {
            error_log("Tirian untone login: $path answered $status");
            return null;
        }
        return $data;
    }

    private function SendCookie($name, $value, $expires)
    {
        setcookie($name, $value, [
            "expires" => $expires,
            "path" => "/",
            "secure" => str_starts_with(FrameworkConfig::Get("URL"), "https://"),
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        if ($value == "") {
            unset($_COOKIE[$name]);
            return;
        }
        $_COOKIE[$name] = $value;
    }
}
