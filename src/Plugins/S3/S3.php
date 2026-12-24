<?php

namespace Tirian\Plugins\S3;

use Aws\Credentials\Credentials;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Plugin;

// the site's bucket, plus any more it names in 'buckets'. any s3 compatible storage (r2, minio, aws)
class S3 extends Plugin
{
    // one per bucket, the main one's name is empty
    private $clients = [];

    function Register()
    {
        if (!class_exists(S3Client::class)) {
            throw new RuntimeException("S3 plugin needs the aws sdk, run: composer require aws/aws-sdk-php");
        }

        $this->Key("S3_BUCKET", "string", required: true, aliases: ["BUCKET_NAME"]);
        $this->Key("S3_ENDPOINT", "string", required: true, aliases: ["BUCKET_ENDPOINT"]);
        $this->Key("S3_ACCESS_KEY_ID", "string", required: true, aliases: ["ACCESS_KEY_ID"]);
        $this->Key("S3_ACCESS_KEY_SECRET", "string", required: true, aliases: ["ACCESS_KEY_SECRET"]);
        // r2 wants auto, aws wants a real region
        $this->Key("S3_REGION", "string", default: "auto");

        foreach ($this->Extra() as $name) {
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                throw new RuntimeException("S3 option 'buckets' has to be a list of lowercase names like ['depot']");
            }
            $prefix = "S3_" . strtoupper($name) . "_";
            $this->Key($prefix . "BUCKET", "string", required: true);
            $this->Key($prefix . "ENDPOINT", "string", default: "");
            $this->Key($prefix . "ACCESS_KEY_ID", "string", default: "");
            $this->Key($prefix . "ACCESS_KEY_SECRET", "string", default: "");
            $this->Key($prefix . "REGION", "string", default: "");
        }
    }

    // names from the 'buckets' option, the site's main bucket isn't in here
    private function Extra()
    {
        return $this->Option("buckets", []);
    }

    // a bucket's own value, extra buckets use the main one's for anything they leave empty
    private function Setting($name, $bucket)
    {
        if ($bucket === null) {
            return FrameworkConfig::Get("S3_" . $name);
        }
        if (!in_array($bucket, $this->Extra(), true)) {
            throw new RuntimeException("There's no S3 bucket called '$bucket', add it to the S3 plugin's 'buckets' option");
        }

        $value = FrameworkConfig::Get("S3_" . strtoupper($bucket) . "_" . $name);
        if ($value == "") {
            return FrameworkConfig::Get("S3_" . $name);
        }
        return $value;
    }

    // $bucket is a name from the 'buckets' option everywhere in here, null is the main one
    static function Bucket($bucket = null)
    {
        return self::Instance()->Setting("BUCKET", $bucket);
    }

    // the raw aws client, for anything the helpers below don't cover
    static function Client($bucket = null)
    {
        $plugin = self::Instance();
        $name = $bucket ?? "";
        if (isset($plugin->clients[$name])) {
            return $plugin->clients[$name];
        }

        $credentials = new Credentials(
            $plugin->Setting("ACCESS_KEY_ID", $bucket),
            $plugin->Setting("ACCESS_KEY_SECRET", $bucket)
        );

        $plugin->clients[$name] = new S3Client([
            "region" => $plugin->Setting("REGION", $bucket),
            "endpoint" => $plugin->Setting("ENDPOINT", $bucket),
            "version" => "latest",
            "credentials" => $credentials,
        ]);
        return $plugin->clients[$name];
    }

    // throws when the upload fails
    static function Put($path, $body, $contentType = null, $bucket = null)
    {
        $args = [
            "Bucket" => self::Bucket($bucket),
            "Key" => $path,
            "Body" => $body,
        ];
        if ($contentType !== null) {
            $args["ContentType"] = $contentType;
        }
        self::Client($bucket)->putObject($args);
    }

    // the file's contents, null when it isn't there
    static function Get($path, $bucket = null)
    {
        try {
            $object = self::Client($bucket)->getObject([
                "Bucket" => self::Bucket($bucket),
                "Key" => $path,
            ]);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() == 404) {
                return null;
            }
            throw $e;
        }
        return (string)$object["Body"];
    }

    static function Exists($path, $bucket = null)
    {
        return self::Client($bucket)->doesObjectExistV2(self::Bucket($bucket), $path);
    }

    // in bytes, null when it isn't there
    static function Size($path, $bucket = null)
    {
        try {
            $result = self::Client($bucket)->headObject([
                "Bucket" => self::Bucket($bucket),
                "Key" => $path,
            ]);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() == 404) {
                return null;
            }
            throw $e;
        }
        return (int)$result["ContentLength"];
    }

    // a url anyone can download the file from until it runs out
    static function PresignGet($path, $seconds = 1800, $bucket = null)
    {
        $client = self::Client($bucket);
        $command = $client->getCommand("GetObject", [
            "Bucket" => self::Bucket($bucket),
            "Key" => $path,
        ]);
        return (string)$client->createPresignedRequest($command, "+" . (int)$seconds . " seconds")->getUri();
    }

    // a url to PUT one file to, whoever uploads has to send the same content type
    static function PresignPut($path, $contentType, $seconds = 3600, $bucket = null)
    {
        $client = self::Client($bucket);
        $command = $client->getCommand("PutObject", [
            "Bucket" => self::Bucket($bucket),
            "Key" => $path,
            "ContentType" => $contentType,
        ]);
        return (string)$client->createPresignedRequest($command, "+" . (int)$seconds . " seconds")->getUri();
    }

    // inside the same bucket, a rename is this and a Delete
    static function Copy($from, $to, $bucket = null)
    {
        self::Client($bucket)->copyObject([
            "Bucket" => self::Bucket($bucket),
            "Key" => $to,
            "CopySource" => self::Bucket($bucket) . "/" . str_replace("%2F", "/", rawurlencode($from)),
        ]);
    }

    static function Delete($path, $bucket = null)
    {
        self::Client($bucket)->deleteObject([
            "Bucket" => self::Bucket($bucket),
            "Key" => $path,
        ]);
    }

    // every file under a prefix, in batches of 1000 (the most s3 deletes at once)
    static function DeleteFolder($prefix, $bucket = null)
    {
        $prefix = rtrim($prefix, "/") . "/";
        // an empty prefix would be the whole bucket
        if ($prefix == "/") {
            throw new RuntimeException("S3::DeleteFolder needs a prefix");
        }

        $client = self::Client($bucket);
        do {
            $objects = $client->listObjectsV2([
                "Bucket" => self::Bucket($bucket),
                "Prefix" => $prefix,
            ]);

            $keys = [];
            foreach ($objects["Contents"] ?? [] as $object) {
                $keys[] = ["Key" => $object["Key"]];
            }
            if (count($keys) == 0) {
                return;
            }

            $result = $client->deleteObjects([
                "Bucket" => self::Bucket($bucket),
                "Delete" => ["Objects" => $keys],
            ]);

            // single files failing don't throw, they only show up here
            if (!empty($result["Errors"])) {
                $error = $result["Errors"][0];
                throw new RuntimeException("Could not delete " . $error["Key"] . ": " . $error["Message"]);
            }
        } while ($objects["IsTruncated"] ?? false);
    }
}
