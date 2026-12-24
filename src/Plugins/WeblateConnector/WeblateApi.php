<?php

namespace Tirian\Plugins\WeblateConnector;

use Tirian\Config\FrameworkConfig;

// every request to weblate goes through here, only ever to WEBLATE_URL
class WeblateApi
{
    // WEBLATE_TOKEN, for the tasks
    public static function Token(): string
    {
        $token = (string)FrameworkConfig::Get("WEBLATE_TOKEN");
        if ($token === "") {
            throw new \Exception("WEBLATE_TOKEN isn't set");
        }
        return $token;
    }

    public static function Project(): string
    {
        $project = (string)FrameworkConfig::Get("WEBLATE_PROJECT");
        if ($project === "") {
            throw new \Exception("WEBLATE_PROJECT isn't set, neither in .env nor as the plugin's 'project' option");
        }
        return $project;
    }

    // $path starts with /api/, $post makes it a POST
    // returns [status, body, error], body is false when nothing answered
    public static function Request(string $path, string $token, ?array $post = null, ?int $timeout = null): array
    {
        $url = WeblateConnector::Url();
        if ($url === "") {
            throw new \Exception("WEBLATE_URL has to be an http or https url");
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url . $path);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Token " . $token,
            "Accept: application/json",
        ]);
        if ($timeout !== null) {
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        }
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        return [$status, $response, curl_error($ch)];
    }

    // weblate's "next" links are full urls, sometimes http ones. only the path and query of them are used
    public static function NextPath(?string $next): ?string
    {
        if ($next === null) {
            return null;
        }
        $path = (string)parse_url($next, PHP_URL_PATH);
        $start = strpos($path, "/api/");
        if ($start === false) {
            throw new \Exception("weblate sent an unexpected next page: " . $next);
        }
        return substr($path, $start) . "?" . parse_url($next, PHP_URL_QUERY);
    }
}
