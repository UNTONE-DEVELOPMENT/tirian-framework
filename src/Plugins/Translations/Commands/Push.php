<?php

namespace Tirian\Plugins\Translations\Commands;

use RuntimeException;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Plugins\Translations\Translations;
use Tirian\Utils\Utils;

// for the workflow translations:workflow writes
class Push extends HarmonyCommand
{
    public static $name = "translations:push";
    public static $group = "Translations";
    public static $description = "extract the strings and push messages.pot to the translations' own repository";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $folder = Translations::Folder();
        // without its own .git this would commit to the site
        if (!file_exists($folder . "/.git")) {
            throw new RuntimeException("$folder isn't a repository of its own, commit messages.pot with the site instead");
        }

        $code = (new Extract())->Run([]);
        if ($code != 0) {
            return $code;
        }

        // skip the commit when only the creation date changed
        $old = Shell::Capture("git show HEAD:messages.pot", $folder);
        $new = file_get_contents($folder . "/messages.pot");
        if ($old[0] == 0 && $this->WithoutDate($old[1]) == $this->WithoutDate($new)) {
            $this->Git("checkout -q -- messages.pot", $folder);
            echo "No string changes\n";
            return 0;
        }

        $commit = $this->Git("rev-parse --short HEAD", Utils::GetRootPath());
        $this->Git("add messages.pot", $folder);
        $this->Git("commit -q -m " . escapeshellarg("update source strings from " . $commit) . " -- messages.pot", $folder);
        $this->Git("push -q origin " . escapeshellarg("HEAD:" . Translations::Branch()), $folder);
        echo "Pushed messages.pot\n";
        return 0;
    }

    private function WithoutDate($text)
    {
        $lines = [];
        foreach (explode("\n", rtrim($text)) as $line) {
            if (!str_contains($line, "POT-Creation-Date")) {
                $lines[] = rtrim($line);
            }
        }
        return implode("\n", $lines);
    }

    private function Git($command, $folder)
    {
        $result = Shell::Capture("git " . $command, $folder);
        if ($result[0] != 0) {
            throw new RuntimeException("git $command failed:\n" . $result[1]);
        }
        return $result[1];
    }
}
