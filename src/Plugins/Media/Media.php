<?php

namespace Tirian\Plugins\Media;

use RuntimeException;
use Tirian\Config\FrameworkConfig;
use Tirian\Database\Connection;
use Tirian\Plugin;
use Tirian\Plugins\S3\S3;
use Tirian\Registries\Migrations;
use Tirian\Registries\Services;
use Tirian\Routing;
use Tirian\Utils\Utils;
use Tirian\ViewStop;

// every uploaded image, one row per unique file keyed by the sha256 of the original
// files live in the bucket under media/{hash}/, the app only stores hashes
// the app says which sizes it wants, the MediaProcessor service makes them
class Media extends Plugin
{
    const FOLDER = "media/";
    const FORMATS = ["webp", "png", "jpg"];
    const MIME_EXTENSIONS = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/gif" => "gif",
        "image/webp" => "webp",
    ];
    const CONTENT_TYPES = [
        "jpg" => "image/jpeg",
        "png" => "image/png",
        "gif" => "image/gif",
        "webp" => "image/webp",
    ];

    // everything GetHashes has looked up this request, null for hashes that don't exist
    private static $cache = [];

    function Register()
    {
        if (!S3::IsEnabled()) {
            throw new RuntimeException("Media needs the S3 plugin, enable S3 before it");
        }

        // the bucket's public url, e.g. https://cdn.example.com/
        $this->Key("MEDIA_URL", "string", required: true);

        $this->AddRoot(Migrations::class, __DIR__ . "/migrations");
        $this->AddRoot(Services::class, __DIR__ . "/Services");
        Migrations::OwnTables(["Tirian_Media", "Tirian_Media_Sizes"]);

        Routing::AddRoute("GET", "/media_proxy/{hash}/{file}", [self::class, "Proxy"], "media");
    }

    // a box to fit the image inside, it's never made bigger than the original
    // null means no limit on that side, Size("webp", null, 300) is 300 tall
    static function Size($format, $width, $height)
    {
        return ["Format" => $format, "Width" => $width, "Height" => $height];
    }

    static function Get($hash)
    {
        $rows = Connection::execSelect("SELECT * FROM Tirian_Media WHERE Hash = ?", "s", [$hash]);
        if (count($rows) == 0) {
            return null;
        }
        return $rows[0];
    }

    static function Folder($hash)
    {
        return self::FOLDER . $hash . "/";
    }

    static function FileName($format, $width, $height, $original)
    {
        if ($original) {
            return "original." . $format;
        }
        return $width . "_" . $height . "." . $format;
    }

    static function URL($hash, $name)
    {
        return rtrim(FrameworkConfig::Get("MEDIA_URL"), "/") . "/" . self::Folder($hash) . $name;
    }

    // same file served from this site, for embeds (discord won't show images straight from the bucket)
    static function ProxyURL($hash, $name)
    {
        return rtrim(FrameworkConfig::Get("URL"), "/") . "/media_proxy/" . $hash . "/" . $name;
    }

    // where the MediaProcessor service finds the original without downloading it again
    static function TempPath($hash)
    {
        $folder = Utils::GetStoragePath() . "/media";
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        return $folder . "/" . $hash;
    }

    // media for every hash in one query, keyed by hash, hashes that don't exist are left out
    // sizes only lists finished files plus the original
    static function GetHashes($hashes)
    {
        $hashes = array_values(array_unique($hashes));

        $missing = [];
        foreach ($hashes as $hash) {
            if (!array_key_exists($hash, self::$cache)) {
                $missing[] = $hash;
            }
        }

        if (count($missing) > 0) {
            foreach ($missing as $hash) {
                self::$cache[$hash] = null;
            }
            foreach (self::FetchHashes($missing) as $hash => $media) {
                self::$cache[$hash] = $media;
            }
        }

        $found = [];
        foreach ($hashes as $hash) {
            if (self::$cache[$hash] !== null) {
                $found[$hash] = self::$cache[$hash];
            }
        }
        return $found;
    }

    private static function FetchHashes($hashes)
    {
        if (FrameworkConfig::Skip("media", ["MEDIA_URL"])) {
            return [];
        }

        $placeholders = implode(", ", array_fill(0, count($hashes), "?"));
        $rows = Connection::execSelect("SELECT Tirian_Media.*,
                Tirian_Media_Sizes.Width AS Size_Width, Tirian_Media_Sizes.Height AS Size_Height,
                Tirian_Media_Sizes.Format AS Size_Format, Tirian_Media_Sizes.Original AS Size_Original,
                EXISTS (
                    SELECT 1 FROM Tirian_Media_Sizes AS Pending
                    WHERE Pending.Hash = Tirian_Media.Hash AND Pending.Ready IN (0, 1)
                ) AS Processing
            FROM Tirian_Media
            LEFT JOIN Tirian_Media_Sizes ON Tirian_Media_Sizes.Hash = Tirian_Media.Hash
                AND (Tirian_Media_Sizes.Ready = 10 OR Tirian_Media_Sizes.Original = 1)
            WHERE Tirian_Media.Hash IN ($placeholders)",
            str_repeat("s", count($hashes)), $hashes);

        $media = [];
        foreach ($rows as $row) {
            $hash = $row["Hash"];

            if (!isset($media[$hash])) {
                $media[$hash] = [
                    "Hash" => $hash,
                    // the original's size, so layouts are right before anything loads
                    "Width" => null,
                    "Height" => null,
                    // sizes are still being made, more will show up
                    "Processing" => $row["Processing"] == 1,
                    "Sizes" => [],
                ];
            }

            if ($row["Size_Format"] === null) {
                continue;
            }

            $original = $row["Size_Original"] == 1;
            $width = (int)$row["Size_Width"];
            $height = (int)$row["Size_Height"];

            if ($original) {
                $media[$hash]["Width"] = $width;
                $media[$hash]["Height"] = $height;
            }

            $media[$hash]["Sizes"][] = [
                "Width" => $width,
                "Height" => $height,
                "Format" => $row["Size_Format"],
                "Original" => $original,
                "URL" => self::URL($hash, self::FileName($row["Size_Format"], $width, $height, $original)),
            ];
        }

        // smallest first
        foreach ($media as &$item) {
            usort($item["Sizes"], function ($a, $b) {
                return $a["Width"] * $a["Height"] - $b["Width"] * $b["Height"];
            });
        }
        unset($item);

        return $media;
    }

    // swaps hashes in rows for their media, every hash is fetched in one query
    // MapHashes($items, "Cover", "Cover_Media") sets $item["Cover_Media"] on each row, null when missing
    static function MapHashes(&$rows, $key, $into)
    {
        $hashes = [];
        foreach ($rows as $row) {
            if (!empty($row[$key])) {
                $hashes[] = $row[$key];
            }
        }

        $media = self::GetHashes($hashes);

        foreach ($rows as &$row) {
            $found = null;
            if (!empty($row[$key]) && isset($media[$row[$key]])) {
                $found = $media[$row[$key]];
            }
            $row[$into] = $found;
        }
        unset($row);
    }

    // boxes are real pixels, ask for double what's shown for sharp images
    // Min and Max never hand out the original

    // smallest size that covers the box, the biggest one there is if none do
    static function Min($media, $width, $height)
    {
        $size = self::MinSize($media, $width, $height);
        if ($size === null) {
            return null;
        }
        return $size["URL"];
    }

    static function MinSize($media, $width, $height)
    {
        $sizes = self::Pickable($media);
        if (count($sizes) == 0) {
            return null;
        }

        foreach ($sizes as $size) {
            if (self::Covers($size, $width, $height)) {
                return $size;
            }
        }
        return $sizes[count($sizes) - 1];
    }

    // biggest size that fits inside the box, the smallest one there is if none do
    static function Max($media, $width, $height)
    {
        $sizes = self::Pickable($media);
        if (count($sizes) == 0) {
            return null;
        }

        $best = null;
        foreach ($sizes as $size) {
            if (self::FitsInside($size, $width, $height)) {
                $best = $size;
            }
        }
        if ($best === null) {
            $best = $sizes[0];
        }
        return $best["URL"];
    }

    static function Original($media)
    {
        if ($media === null) {
            return null;
        }
        foreach ($media["Sizes"] as $size) {
            if ($size["Original"]) {
                return $size["URL"];
            }
        }
        return null;
    }

    // what Lightbox.open() takes in js: the original, with the smallest size as the thumbnail
    static function LightboxItem($media, $alt = "", $caption = "")
    {
        if ($media === null) {
            return null;
        }

        $original = self::Original($media);
        $thumb = $original;
        $sizes = self::Pickable($media);
        if (count($sizes) > 0) {
            $thumb = $sizes[0]["URL"];
        }

        return [
            "src" => $original,
            "thumb" => $thumb,
            "alt" => $alt,
            "caption" => $caption,
            "width" => $media["Width"],
            "height" => $media["Height"],
        ];
    }

    private static function Pickable($media)
    {
        if ($media === null) {
            return [];
        }

        $sizes = [];
        foreach ($media["Sizes"] as $size) {
            if ($size["Original"]) {
                continue;
            }
            $sizes[] = $size;
        }
        return $sizes;
    }

    private static function Covers($size, $width, $height)
    {
        if ($width !== null && $size["Width"] < $width) {
            return false;
        }
        if ($height !== null && $size["Height"] < $height) {
            return false;
        }
        return true;
    }

    private static function FitsInside($size, $width, $height)
    {
        if ($width !== null && $size["Width"] > $width) {
            return false;
        }
        if ($height !== null && $size["Height"] > $height) {
            return false;
        }
        return true;
    }

    // stores a file and queues the sizes it needs, null if it isn't an image we take
    // the same file uploaded twice is only stored once, it just gets whatever sizes it was missing
    static function Upload($path, $sizes, $uploader = null)
    {
        $info = self::ReadImage($path);
        if ($info === null) {
            return null;
        }

        $hash = hash_file("sha256", $path);

        if (!self::Lock($hash, 30)) {
            throw new RuntimeException("Could not lock media " . $hash);
        }
        try {
            if (self::Get($hash) === null) {
                // file first, the row existing means the original is there
                $name = self::FileName($info["Extension"], null, null, true);
                S3::Put(self::Folder($hash) . $name, file_get_contents($path), self::CONTENT_TYPES[$info["Extension"]]);
                self::Create($hash, $info, $uploader);
            }
        } finally {
            self::Unlock($hash);
        }

        copy($path, self::TempPath($hash));

        self::QueueSizes($hash, $sizes);
        return $hash;
    }

    // files go first, if that fails the rows are still there to try again
    static function Delete($hash)
    {
        if (!self::Lock($hash, 30)) {
            throw new RuntimeException("Could not lock media " . $hash);
        }
        try {
            S3::DeleteFolder(self::Folder($hash));
            Connection::execOperation("DELETE FROM Tirian_Media_Sizes WHERE Hash = ?", "s", [$hash]);
            Connection::execOperation("DELETE FROM Tirian_Media WHERE Hash = ?", "s", [$hash]);
        } finally {
            self::Unlock($hash);
        }
        unset(self::$cache[$hash]);

        $temp = self::TempPath($hash);
        if (is_file($temp)) {
            unlink($temp);
        }
    }

    // hash => distance for images that look close to this one, closest first, for "already uploaded this?" hints
    // distance is how many of the 64 bits can differ
    // finds nothing until the processor is done with the file, see Processing in GetHashes
    static function Similar($hash, $distance = 10)
    {
        // compared in sql, 64 bit unsigned doesn't survive php
        $rows = Connection::execSelect("SELECT Other.Hash, BIT_COUNT(This.Perceptual_Hash ^ Other.Perceptual_Hash) AS Distance FROM Tirian_Media AS This
            JOIN Tirian_Media AS Other ON Other.Hash != This.Hash AND Other.Perceptual_Hash IS NOT NULL
            WHERE This.Hash = ? AND This.Perceptual_Hash IS NOT NULL
                AND BIT_COUNT(This.Perceptual_Hash ^ Other.Perceptual_Hash) <= ?
            ORDER BY Distance ASC",
            "si", [$hash, $distance]);

        $hashes = [];
        foreach ($rows as $row) {
            $hashes[$row["Hash"]] = (int)$row["Distance"];
        }
        return $hashes;
    }

    // a named lock per hash, held by this database connection until Unlock or the request ends
    static function Lock($hash, $seconds)
    {
        $rows = Connection::execSelect("SELECT GET_LOCK(?, ?) AS Got", "si", [self::LockName($hash), $seconds]);
        return $rows[0]["Got"] == 1;
    }

    static function Unlock($hash)
    {
        Connection::execSelect("SELECT RELEASE_LOCK(?) AS Released", "s", [self::LockName($hash)]);
    }

    // lock names are capped at 64 characters
    private static function LockName($hash)
    {
        return "media_" . substr($hash, 0, 50);
    }

    // only reads the header, null if it isn't an image we take
    // the size is a first guess, the processor overwrites it
    static function ReadImage($path)
    {
        $info = @getimagesize($path);
        if ($info === false) {
            return null;
        }
        if (!isset(self::MIME_EXTENSIONS[$info["mime"]])) {
            return null;
        }

        return [
            "Extension" => self::MIME_EXTENSIONS[$info["mime"]],
            "Width" => $info[0],
            "Height" => $info[1],
        ];
    }

    private static function Create($hash, $info, $uploader)
    {
        // INSERT IGNORE in case the same file is being stored twice at the same moment
        Connection::execOperation("INSERT IGNORE INTO Tirian_Media (Hash, First_Uploader) VALUES (?, ?)",
            "si", [$hash, $uploader]);

        if (self::GetOriginal($hash) === null) {
            self::AddSize($hash, $info["Extension"], $info["Width"], $info["Height"], true, 0);
        }
    }

    static function GetOriginal($hash)
    {
        $rows = Connection::execSelect("SELECT * FROM Tirian_Media_Sizes WHERE Hash = ? AND Original = 1 LIMIT 1", "s", [$hash]);
        if (count($rows) == 0) {
            return null;
        }
        return $rows[0];
    }

    static function AddSize($hash, $format, $width, $height, $original, $ready)
    {
        $isOriginal = 0;
        if ($original) {
            $isOriginal = 1;
        }

        Connection::execOperation("INSERT INTO Tirian_Media_Sizes (Hash, Width, Height, Format, Original, Ready) VALUES (?, ?, ?, ?, ?, ?)",
            "siisii", [$hash, $width, $height, $format, $isOriginal, $ready]);
    }

    // asks the processor for any of these sizes the hash doesn't have yet
    static function QueueSizes($hash, $sizes)
    {
        $original = self::GetOriginal($hash);
        $existing = Connection::execSelect("SELECT * FROM Tirian_Media_Sizes WHERE Hash = ? AND Original = 0", "s", [$hash]);

        foreach ($sizes as $size) {
            if (!in_array($size["Format"], self::FORMATS)) {
                throw new RuntimeException("Media can't make " . $size["Format"] . ", only " . implode(", ", self::FORMATS));
            }

            if (self::AlreadyHas($original, $existing, $size)) {
                continue;
            }

            self::AddSize($hash, $size["Format"], $size["Width"], $size["Height"], false, 0);
            $existing[] = ["Width" => $size["Width"], "Height" => $size["Height"], "Format" => $size["Format"], "Ready" => 0];
        }
    }

    // finished rows have their real size, waiting ones still have the box that was asked for
    private static function AlreadyHas($original, $existing, $size)
    {
        foreach ($existing as $row) {
            if ($row["Ready"] != 10 && $row["Width"] == $size["Width"] && $row["Height"] == $size["Height"] && $row["Format"] == $size["Format"]) {
                return true;
            }
        }

        // only trusted once the processor has measured it
        if ($original === null || $original["Ready"] != 10) {
            return false;
        }

        $fit = self::FitInside($original, $size);
        foreach ($existing as $row) {
            if ($row["Ready"] == 10 && $row["Width"] == $fit["Width"] && $row["Height"] == $fit["Height"] && $row["Format"] == $size["Format"]) {
                return true;
            }
        }
        return false;
    }

    // what a requested box comes out as: fit inside, never bigger than the original
    static function FitInside($original, $size)
    {
        $scale = 1;
        if ($size["Width"] !== null) {
            $scale = min($scale, $size["Width"] / $original["Width"]);
        }
        if ($size["Height"] !== null) {
            $scale = min($scale, $size["Height"] / $original["Height"]);
        }
        return [
            "Width" => max(1, (int)round($original["Width"] * $scale)),
            "Height" => max(1, (int)round($original["Height"] * $scale)),
        ];
    }

    // GET /media_proxy/{hash}/{file}, files never change so cloudflare can keep them forever
    static function Proxy()
    {
        $hash = Routing::$arguments["hash"] ?? "";
        $file = Routing::$arguments["file"] ?? "";

        if (!preg_match('/^[0-9a-f]{64}$/', $hash) || !preg_match('/^(original|\d+_\d+)\.(webp|png|jpg|gif)$/', $file, $match)) {
            throw ViewStop::Message(404, "Not found");
        }

        $body = S3::Get(self::Folder($hash) . $file);
        if ($body === null) {
            throw ViewStop::Message(404, "Not found");
        }

        header("Content-Type: " . self::CONTENT_TYPES[$match[2]]);
        header("Content-Length: " . strlen($body));
        header("Cache-Control: public, max-age=31536000, immutable");
        echo $body;
    }
}
