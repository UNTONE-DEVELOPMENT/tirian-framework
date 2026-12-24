<?php

namespace Tirian\Plugins\Media\DataControllers;

use Tirian\API\DataController;
use Tirian\Database\Connection;

// php's queries on Tirian_Media and Tirian_Media_Sizes, use Media for anything else
// the MediaProcessor service has its own
class TirianMedia extends DataController
{
    static function Get($hash)
    {
        $rows = Connection::execSelect("SELECT * FROM Tirian_Media WHERE Hash = ?", "s", [$hash]);
        if (count($rows) == 0) {
            return null;
        }
        return $rows[0];
    }

    // one row per finished size and original, Size_Format is null for media without any
    static function WithSizes($hashes)
    {
        $placeholders = implode(", ", array_fill(0, count($hashes), "?"));
        return Connection::execSelect("SELECT Tirian_Media.*,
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
    }

    static function Create($hash, $uploader)
    {
        // INSERT IGNORE in case the same file is being stored twice at the same moment
        Connection::execOperation("INSERT IGNORE INTO Tirian_Media (Hash, First_Uploader) VALUES (?, ?)",
            "si", [$hash, $uploader]);
    }

    static function Delete($hash)
    {
        Connection::execOperation("DELETE FROM Tirian_Media_Sizes WHERE Hash = ?", "s", [$hash]);
        Connection::execOperation("DELETE FROM Tirian_Media WHERE Hash = ?", "s", [$hash]);
    }

    static function Similar($hash, $distance)
    {
        // compared in sql, 64 bit unsigned doesn't survive php
        return Connection::execSelect("SELECT Other.Hash, BIT_COUNT(This.Perceptual_Hash ^ Other.Perceptual_Hash) AS Distance FROM Tirian_Media AS This
            JOIN Tirian_Media AS Other ON Other.Hash != This.Hash AND Other.Perceptual_Hash IS NOT NULL
            WHERE This.Hash = ? AND This.Perceptual_Hash IS NOT NULL
                AND BIT_COUNT(This.Perceptual_Hash ^ Other.Perceptual_Hash) <= ?
            ORDER BY Distance ASC",
            "si", [$hash, $distance]);
    }

    static function GetOriginal($hash)
    {
        $rows = Connection::execSelect("SELECT * FROM Tirian_Media_Sizes WHERE Hash = ? AND Original = 1 LIMIT 1", "s", [$hash]);
        if (count($rows) == 0) {
            return null;
        }
        return $rows[0];
    }

    // everything but the original, waiting ones too
    static function GetSizes($hash)
    {
        return Connection::execSelect("SELECT * FROM Tirian_Media_Sizes WHERE Hash = ? AND Original = 0", "s", [$hash]);
    }

    static function AddSize($hash, $format, $width, $height, $isOriginal, $ready)
    {
        Connection::execOperation("INSERT INTO Tirian_Media_Sizes (Hash, Width, Height, Format, Original, Ready) VALUES (?, ?, ?, ?, ?, ?)",
            "siisii", [$hash, $width, $height, $format, $isOriginal, $ready]);
    }

    // someone else can be using the same file, so only the name on it goes
    // whatever used it (a post, a pfp) belongs to the site, that's where the file gets deleted
    static function ScrubUser($userId)
    {
        Connection::execOperation("UPDATE Tirian_Media SET First_Uploader = NULL WHERE First_Uploader = ?", "i", [$userId]);
    }
}
