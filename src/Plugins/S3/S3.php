<?php

namespace Tirian\Plugins\S3;

use Aws\Credentials\Credentials;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Plugin;

// one bucket per site, any s3 compatible storage (r2, minio, aws)
class S3 extends Plugin
{
    private $client = null;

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
    }

    static function Bucket()
    {
        return FrameworkConfig::Get("S3_BUCKET");
    }

    // the raw aws client, for anything the helpers below don't cover
    static function Client()
    {
        $plugin = self::Instance();
        if ($plugin->client !== null) {
            return $plugin->client;
        }

        $credentials = new Credentials(
            FrameworkConfig::Get("S3_ACCESS_KEY_ID"),
            FrameworkConfig::Get("S3_ACCESS_KEY_SECRET")
        );

        $plugin->client = new S3Client([
            "region" => FrameworkConfig::Get("S3_REGION"),
            "endpoint" => FrameworkConfig::Get("S3_ENDPOINT"),
            "version" => "latest",
            "credentials" => $credentials,
        ]);
        return $plugin->client;
    }

    // throws when the upload fails
    static function Put($path, $body, $contentType = null)
    {
        $args = [
            "Bucket" => self::Bucket(),
            "Key" => $path,
            "Body" => $body,
        ];
        if ($contentType !== null) {
            $args["ContentType"] = $contentType;
        }
        self::Client()->putObject($args);
    }

    // the file's contents, null when it isn't there
    static function Get($path)
    {
        try {
            $object = self::Client()->getObject([
                "Bucket" => self::Bucket(),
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

    static function Exists($path)
    {
        return self::Client()->doesObjectExistV2(self::Bucket(), $path);
    }

    static function Delete($path)
    {
        self::Client()->deleteObject([
            "Bucket" => self::Bucket(),
            "Key" => $path,
        ]);
    }

    // every file under a prefix, in batches of 1000 (the most s3 deletes at once)
    static function DeleteFolder($prefix)
    {
        $prefix = rtrim($prefix, "/") . "/";
        // an empty prefix would be the whole bucket
        if ($prefix == "/") {
            throw new RuntimeException("S3::DeleteFolder needs a prefix");
        }

        $client = self::Client();
        do {
            $objects = $client->listObjectsV2([
                "Bucket" => self::Bucket(),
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
                "Bucket" => self::Bucket(),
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
