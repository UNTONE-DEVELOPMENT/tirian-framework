<?php

namespace Tirian\Plugins\OauthLogin;

use RuntimeException;
use Tirian\API\Response;
use Tirian\Config\FrameworkConfig;
use Tirian\Frontend\View;
use Tirian\Plugin;
use Tirian\Plugins\Session\Session;
use Tirian\Registries\Views;
use Tirian\ViewStop;

class OauthLogin extends Plugin
{
    public static $name = "oauth";
    public static $prefix = "OAUTH";

    const STATE_COOKIE = "oauth_state";

    // {untone} is replaced with OAUTH_UNTONE_URL
    const PROVIDERS = [
        "untone" => [
            "authorize" => "{untone}/oauth/authorize",
            "token" => "{untone}/api/oauth/token",
            "me" => "{untone}/api/users/me",
            "scope" => "identify",
            // untone's /me has no avatar
            "fields" => ["id" => "id", "username" => "username", "avatar" => "avatar"],
        ],
        "osu" => [
            "authorize" => "https://osu.ppy.sh/oauth/authorize",
            "token" => "https://osu.ppy.sh/oauth/token",
            "me" => "https://osu.ppy.sh/api/v2/me",
            "scope" => "identify",
            "fields" => ["id" => "id", "username" => "username", "avatar" => "avatar_url"],
        ],
    ];

    function Register()
    {
        $provider = $this->Option("provider");
        if (!is_string($provider) || !isset(self::PROVIDERS[$provider])) {
            throw new RuntimeException("OauthLogin option 'provider' has to be one of: " . implode(", ", array_keys(self::PROVIDERS)));
        }
        if (!is_callable($this->Option("on_login"))) {
            throw new RuntimeException("OauthLogin option 'on_login' has to be a callable like [\\App\\Auth::class, 'OnLogin']");
        }
        if (!Session::IsEnabled()) {
            throw new RuntimeException("OauthLogin needs the Session plugin, enable Session before it");
        }

        $this->Key("OAUTH_CLIENT_ID", "string", required: true, aliases: ["CLIENT_ID"]);
        $this->Key("OAUTH_CLIENT_SECRET", "string", required: true, aliases: ["CLIENT_SECRET"]);
        $this->Key("OAUTH_UNTONE_URL", "string", required: $provider == "untone", default: "", aliases: ["UNTONE_ID"]);

        $this->AddRoot(Views::class, __DIR__ . "/views");
    }

    // the provider definition with urls filled in, option 'urls' overrides any of them
    private function Provider()
    {
        $provider = self::PROVIDERS[$this->Option("provider")];

        $base = rtrim(FrameworkConfig::Get("OAUTH_UNTONE_URL"), "/");
        foreach (["authorize", "token", "me"] as $name) {
            $provider[$name] = str_replace("{untone}", $base, $provider[$name]);
        }

        $urls = $this->Option("urls", []);
        foreach ($urls as $name => $url) {
            $provider[$name] = $url;
        }
        return $provider;
    }

    private function RedirectUri()
    {
        $url = rtrim(FrameworkConfig::Get("URL"), "/");
        if ($url == "") {
            throw new RuntimeException("OauthLogin needs URL set in .env to build the redirect uri");
        }
        return $url . "/oauth";
    }

    private function Cookie($name, $value, $expires)
    {
        $https = str_starts_with(FrameworkConfig::Get("URL"), "https://");
        setcookie($name, $value, [
            "expires" => $expires,
            "path" => "/",
            "secure" => $https,
            "httponly" => true,
            "samesite" => "Lax",
        ]);
    }

    // runs for every page that gets shown, so logging in goes back to the last one
    static function RememberPage()
    {
        if (!self::IsEnabled() || headers_sent()) {
            return;
        }
        // sitemaps, fragments and other things that aren't pages
        if (View::$layoutName == "" || ($_SERVER["HTTP_SEC_FETCH_DEST"] ?? "") == "iframe") {
            return;
        }
        if (http_response_code() >= 400 || self::IsShared()) {
            return;
        }
        Session::RememberPath(null, 0);
    }

    // a cookie would end up in a cache, or stop the page from being cached
    private static function IsShared()
    {
        if (Session::IsBlocked()) {
            return true;
        }
        foreach (headers_list() as $header) {
            if (stripos($header, "Cache-Control: public") === 0) {
                return true;
            }
        }
        return false;
    }

    // /login sends the visitor to the provider
    static function Login()
    {
        $plugin = self::Instance();
        $provider = $plugin->Provider();

        // the state cookie has to live on the same host the provider sends people back to
        $url = rtrim(FrameworkConfig::Get("URL"), "/");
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

        $state = bin2hex(random_bytes(16));
        $plugin->Cookie(self::STATE_COOKIE, $state, time() + 600);
        // /login?next=/somewhere wins over the last page
        if (isset($_GET["next"])) {
            Session::RememberPath($_GET["next"]);
        }

        $query = http_build_query([
            "client_id" => FrameworkConfig::Get("OAUTH_CLIENT_ID"),
            "redirect_uri" => $plugin->RedirectUri(),
            "response_type" => "code",
            "scope" => $provider["scope"],
            "state" => $state,
        ]);
        $separator = "?";
        if (str_contains($provider["authorize"], "?")) {
            $separator = "&";
        }
        throw new ViewStop(302, $provider["authorize"] . $separator . $query);
    }

    // /oauth is where the provider sends them back
    static function Callback()
    {
        $plugin = self::Instance();
        $provider = $plugin->Provider();

        $expected = $_COOKIE[self::STATE_COOKIE] ?? "";
        $plugin->Cookie(self::STATE_COOKIE, "", time() - 3600);

        $state = $_GET["state"] ?? "";
        if (!is_string($state) || $expected == "" || !hash_equals($expected, $state)) {
            throw ViewStop::Message(400, "Login failed, the login session expired. Go to /login to try again");
        }
        if (isset($_GET["error"])) {
            throw ViewStop::Message(400, "Login was cancelled or refused by the provider");
        }
        $code = $_GET["code"] ?? "";
        if (!is_string($code) || $code == "") {
            throw ViewStop::Message(400, "Login failed, the provider did not send a code");
        }

        $token = $plugin->Request($provider["token"], [
            "client_id" => FrameworkConfig::Get("OAUTH_CLIENT_ID"),
            "client_secret" => FrameworkConfig::Get("OAUTH_CLIENT_SECRET"),
            "code" => $code,
            "grant_type" => "authorization_code",
            "redirect_uri" => $plugin->RedirectUri(),
        ]);
        if (!isset($token["access_token"])) {
            throw ViewStop::Message(502, "Login failed, the provider did not give an access token");
        }

        $raw = $plugin->Request($provider["me"], null, $token["access_token"]);
        $fields = $provider["fields"];
        if (!isset($raw[$fields["id"]])) {
            throw ViewStop::Message(502, "Login failed, the provider did not say who you are");
        }

        $user = [
            "provider" => $plugin->Option("provider"),
            "id" => $raw[$fields["id"]],
            "username" => $raw[$fields["username"]] ?? "",
            "avatar" => $raw[$fields["avatar"]] ?? "",
            "raw" => $raw,
            "token" => $token,
        ];

        $result = call_user_func($plugin->Option("on_login"), $user);

        if ($result instanceof ViewStop) {
            throw $result;
        }
        if ($result instanceof Response) {
            throw new ViewStop(200, null, $result->ReturnJson());
        }
        if ($result === null || $result === false) {
            throw ViewStop::Message(500, "Login failed");
        }

        if (!Session::CanAddAccount($result)) {
            throw ViewStop::Message(403, "You're already logged into " . Session::MaxAccountCount() . " accounts, log out of one first");
        }
        Session::Login($result);
        throw new ViewStop(302, Session::ReturnPath("/"));
    }

    static function Logout()
    {
        self::Instance();
        Session::Logout();
        throw new ViewStop(302, "/");
    }

    // posts when $post is given, otherwise a get with the bearer token, returns the decoded json
    private function Request($url, $post = null, $bearer = null)
    {
        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_TIMEOUT, 15);
        curl_setopt($curl, CURLOPT_HTTPHEADER, ["Accept: application/json"]);
        if ($post !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        if ($bearer !== null) {
            curl_setopt($curl, CURLOPT_HTTPHEADER, ["Accept: application/json", "Authorization: Bearer " . $bearer]);
        }

        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($body === false || $status >= 400) {
            error_log("Tirian oauth: $url answered $status");
            throw ViewStop::Message(502, "Could not reach the login provider, please try again later (error " . $status . ")");
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw ViewStop::Message(502, "The login provider sent something unexpected");
        }
        return $data;
    }
}
