<?php

namespace Tirian\Plugins\Translations\Commands;

use RuntimeException;
use Tirian\Harmony\HarmonyCommand;
use Tirian\Internals\Shell;
use Tirian\Plugins\Translations\Translations;
use Tirian\Utils\Utils;

class Workflow extends HarmonyCommand
{
    const FILE = ".github/workflows/translations.yml";

    public static $name = "translations:workflow";
    public static $group = "Translations";
    public static $description = "write a github workflow that runs translations:push on every push to main";
    public static $allowInvalidConfig = true;

    function Run($params)
    {
        $root = Utils::GetRootPath();
        $file = $root . "/" . self::FILE;
        if (file_exists($file)) {
            throw new RuntimeException(self::FILE . " is already there, delete it first to get a new one");
        }

        $folder = Translations::Folder();
        if (!file_exists($folder . "/.git")) {
            throw new RuntimeException("$folder isn't a repository of its own, add it with git submodule add first");
        }
        if (!str_starts_with($folder, $root . "/")) {
            throw new RuntimeException("$folder is outside the site, a workflow can't put it there");
        }

        // https://github.com/me/my-lang.git and git@github.com:me/my-lang.git
        $url = Shell::Capture("git remote get-url origin", $folder)[1];
        if (!preg_match('#github\.com[/:]([^/]+/[^/]+?)(\.git)?/?$#', trim($url), $match)) {
            throw new RuntimeException("The translations aren't on GitHub: $url");
        }

        $text = strtr(file_get_contents(dirname(__DIR__) . "/workflow.yml"), [
            "__REPOSITORY__" => $match[1],
            "__BRANCH__" => Translations::Branch(),
            "__FOLDER__" => substr($folder, strlen($root) + 1),
            "__NAME__" => "github-actions[bot]",
            "__EMAIL__" => "github-actions[bot]@users.noreply.github.com",
        ]);
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        file_put_contents($file, $text);

        echo "Wrote " . self::FILE . "\n";
        echo "It needs a LANG_REPO_TOKEN secret, a token that can write to " . $match[1] . "\n";
        return 0;
    }
}
