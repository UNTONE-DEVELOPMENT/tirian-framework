<?php

namespace Tirian\Plugins\Deploy;

use Tirian\Config\FrameworkConfig;
use Tirian\Deploy\Deployer;
use Tirian\Deploy\GitHub;
use Tirian\Maintenance;
use Tirian\Plugin;
use Tirian\Routing;

class Deploy extends Plugin
{
    const WEBHOOK_PATH = "/api/deploy/webhook";

    function Register()
    {
        $this->Key("repositoryOwner", "string", required: true, source: "json");
        $this->Key("repository", "string", required: true, source: "json");
        // seconds between checks for the finished workflow run, and how long to wait at most
        $this->Key("waitSeconds", "int", default: 15, source: "json");
        $this->Key("timeoutSeconds", "int", default: 1800, source: "json");
        $this->Key("DEPLOY_GITHUB_TOKEN", "string", required: true);
        $this->Key("DEPLOY_GITHUB_API", "string", default: "https://api.github.com");

        // deploys are started by hand unless the webhook is turned on
        if (!$this->WebhookEnabled()) {
            return;
        }

        $this->Key("DEPLOY_WEBHOOK_SECRET", "string", required: true);
        Routing::AddRoute("POST", self::WEBHOOK_PATH, [self::class, "Webhook"], "Deploy plugin webhook");

        // the maintenance check runs before OnRequest, so the bypass has to be set here
        if (PHP_SAPI != "cli" && $this->IsWebhookRequest()) {
            Maintenance::Bypass();
        }
    }

    function WebhookEnabled()
    {
        return $this->Option("webhook", false) === true;
    }

    private function IsWebhookRequest()
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? "/", PHP_URL_PATH);
        return $path == self::WEBHOOK_PATH;
    }

    function GitHub()
    {
        return new GitHub(
            FrameworkConfig::Get("DEPLOY_GITHUB_API"),
            FrameworkConfig::Get("DEPLOY_GITHUB_TOKEN"),
            FrameworkConfig::Get("repositoryOwner"),
            FrameworkConfig::Get("repository")
        );
    }

    function WaitSeconds()
    {
        return max(1, FrameworkConfig::Get("waitSeconds"));
    }

    function TimeoutSeconds()
    {
        return FrameworkConfig::Get("timeoutSeconds");
    }

    static function Webhook()
    {
        self::Instance();
        header("Content-Type: application/json");

        $body = file_get_contents("php://input");
        $signature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? "";
        $expected = "sha256=" . hash_hmac("sha256", $body, FrameworkConfig::Get("DEPLOY_WEBHOOK_SECRET"));
        if ($signature == "" || !hash_equals($expected, $signature)) {
            http_response_code(401);
            echo json_encode(["success" => false, "message" => "bad_signature"]);
            return;
        }

        $event = $_SERVER['HTTP_X_GITHUB_EVENT'] ?? "";
        if ($event == "ping") {
            echo json_encode(["success" => true, "message" => "pong"]);
            return;
        }

        $data = json_decode($body, true);
        $ref = "";
        if (is_array($data) && isset($data["ref"]) && is_string($data["ref"])) {
            $ref = $data["ref"];
        }
        $deleted = is_array($data) && !empty($data["deleted"]);

        // only pushed tags deploy
        if ($event != "push" || !str_starts_with($ref, "refs/tags/") || $deleted) {
            echo json_encode(["success" => true, "message" => "ignored"]);
            return;
        }

        $tag = substr($ref, strlen("refs/tags/"));
        if (!Deployer::IsValidTag($tag)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "bad_tag"]);
            return;
        }

        Deployer::Spawn($tag);
        http_response_code(202);
        echo json_encode(["success" => true, "message" => "deploy started", "content" => ["tag" => $tag]]);
    }
}
