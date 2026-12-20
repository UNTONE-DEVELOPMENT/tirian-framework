<?php

namespace Tirian\Deploy;

use RuntimeException;

class GitHub
{
    private $api = "";
    private $token = "";
    private $repository = "";

    function __construct($api, $token, $owner, $repository)
    {
        $this->api = rtrim($api, "/");
        $this->token = $token;
        $this->repository = $owner . "/" . $repository;
    }

    // the finished or running deploy.yml run for a commit, or null if there is none yet
    function RunForSha($sha)
    {
        $path = "/repos/" . $this->repository . "/actions/workflows/deploy.yml/runs?head_sha=" . urlencode($sha) . "&per_page=10";
        $data = $this->Get($path);

        $runs = [];
        if (isset($data["workflow_runs"])) {
            $runs = $data["workflow_runs"];
        }
        foreach ($runs as $run) {
            if (isset($run["head_sha"]) && $run["head_sha"] != $sha) {
                continue;
            }
            return $run;
        }
        return null;
    }

    // id of an artifact of a run, or null
    function ArtifactId($runId, $name)
    {
        $data = $this->Get("/repos/" . $this->repository . "/actions/runs/" . $runId . "/artifacts");

        $artifacts = [];
        if (isset($data["artifacts"])) {
            $artifacts = $data["artifacts"];
        }
        foreach ($artifacts as $artifact) {
            if ($artifact["name"] == $name) {
                return $artifact["id"];
            }
        }
        return null;
    }

    function Download($artifactId, $file)
    {
        $this->Request("/repos/" . $this->repository . "/actions/artifacts/" . $artifactId . "/zip", $file);
    }

    private function Get($path)
    {
        $body = $this->Request($path, null);
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException("GitHub answered $path with something that is not json");
        }
        return $data;
    }

    // returns the body, or writes it to $file
    private function Request($path, $file)
    {
        $ch = curl_init($this->api . $path);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: token " . $this->token,
            "User-Agent: tirian-deploy",
            "Accept: application/vnd.github+json",
        ]);

        $handle = null;
        if ($file !== null) {
            $handle = fopen($file, "wb");
            curl_setopt($ch, CURLOPT_FILE, $handle);
        } else {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        }

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($handle !== null) {
            fclose($handle);
        }

        if ($code != 200) {
            if ($file !== null && file_exists($file)) {
                unlink($file);
            }
            $message = "GitHub request failed: $path (HTTP $code)";
            if ($error != "") {
                $message .= " " . $error;
            }
            throw new RuntimeException($message);
        }
        return $body;
    }
}
