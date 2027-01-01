<?php

namespace Tirian\Frontend;

use RuntimeException;
use Tirian\Config\Project;
use Tirian\Internals\Shell;
use Tirian\Utils\Utils;

// production build and the app.tar.gz bundle that ci uploads
class Builder
{
    const ARTIFACT = "app.tar.gz";

    // $onLine gets the output, null prints it. $keepOld leaves the files of older builds where they are
    static function Build($onLine = null, $keepOld = false)
    {
        Vite::Check();
        if ($onLine === null) {
            $onLine = function ($line) {
                echo $line . "\n";
            };
        }

        $env = array_merge(getenv(), Vite::Env());
        if ($keepOld) {
            $env["TIRIAN_KEEP_OLD"] = "1";
        }
        $code = Shell::Run(Vite::Command("build"), Vite::Dir(), $onLine, $env);
        if ($code != 0) {
            throw new RuntimeException("Frontend build failed (exit code $code)");
        }
        if (!file_exists(Utils::GetRootPath() . "/public/dist/.vite/manifest.json")) {
            throw new RuntimeException("Frontend build finished but public/dist/.vite/manifest.json is missing");
        }
        // goes in public/dist so it's part of the artifact
        Licences::Write();
    }

    // public/dist plus any paths listed in tirian.json "artifact"
    static function Artifact($onLine = null)
    {
        $paths = ["public/dist"];
        if (is_dir(Utils::GetStoragePath() . "/sourcemaps")) {
            $paths[] = "storage/sourcemaps";
        }
        $extra = Project::Json("artifact", []);
        if (is_array($extra)) {
            foreach ($extra as $path) {
                $paths[] = $path;
            }
        }

        $command = "tar -czf " . escapeshellarg(self::ARTIFACT);
        foreach ($paths as $path) {
            if (!file_exists(Utils::GetRootPath() . "/" . $path)) {
                throw new RuntimeException("Artifact path $path does not exist");
            }
            $command .= " " . escapeshellarg($path);
        }

        $code = Shell::Run($command, Utils::GetRootPath(), $onLine);
        if ($code != 0) {
            throw new RuntimeException("Could not write " . self::ARTIFACT . " (tar exit code $code)");
        }
        return Utils::GetRootPath() . "/" . self::ARTIFACT;
    }
}
