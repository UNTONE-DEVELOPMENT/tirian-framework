<?php

namespace Tirian\Deploy;

use RuntimeException;
use Throwable;
use Tirian\Config\FrameworkConfig;
use Tirian\Config\Project;
use Tirian\Frontend\Builder;
use Tirian\Internals\Bun;
use Tirian\Internals\Shell;
use Tirian\Maintenance;
use Tirian\Plugins\Deploy\Deploy;
use Tirian\Registries\Services;
use Tirian\Utils\Utils;

// the deploy itself, harmony deploy and the webhook both end up here
class Deployer
{
    const ARTIFACT_NAME = "app-bundle";

    private static $lock = null;

    static function LogPath()
    {
        return Utils::GetStoragePath() . "/deploy.log";
    }

    static function Log($message)
    {
        $line = "[" . date("Y-m-d H:i:s") . "] " . $message . "\n";
        echo $line;

        $folder = Utils::GetStoragePath();
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        file_put_contents(self::LogPath(), $line, FILE_APPEND);
    }

    static function IsValidTag($tag)
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $tag) === 1;
    }

    // starts harmony deploy in the background and returns right away
    static function Spawn($tag)
    {
        $command = "cd " . escapeshellarg(Utils::GetRootPath()) . " && ";
        $command .= "nohup " . escapeshellarg(Shell::PhpBinary()) . " harmony deploy " . escapeshellarg($tag) . " --artifact";
        $command .= " > /dev/null 2>&1 &";
        exec($command);
    }

    private static function LockPath()
    {
        return Utils::GetStoragePath() . "/deploy.lock";
    }

    private static function QueuePath()
    {
        return Utils::GetStoragePath() . "/deploy.queue";
    }

    // true when this process now owns the lock
    static function Lock($tag)
    {
        $folder = Utils::GetStoragePath();
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        $handle = fopen(self::LockPath(), "c+");
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle !== false) {
                fclose($handle);
            }
            return false;
        }

        ftruncate($handle, 0);
        fwrite($handle, json_encode(["pid" => getmypid(), "tag" => $tag, "since" => time()]));
        fflush($handle);
        self::$lock = $handle;
        return true;
    }

    static function Unlock()
    {
        if (self::$lock === null) {
            return;
        }
        flock(self::$lock, LOCK_UN);
        fclose(self::$lock);
        self::$lock = null;
    }

    // only the newest request is kept
    static function Queue($tag, $artifact)
    {
        file_put_contents(self::QueuePath(), json_encode(["tag" => $tag, "artifact" => $artifact]));
    }

    static function TakeQueue()
    {
        if (!file_exists(self::QueuePath())) {
            return null;
        }
        $data = json_decode(file_get_contents(self::QueuePath()), true);
        unlink(self::QueuePath());
        if (!is_array($data)) {
            return null;
        }
        return $data;
    }

    // $artifact is null (build on the server), true (download from github) or a file path
    static function Start($tag, $artifact)
    {
        // classes loaded after composer install could come from changed files
        class_exists(Maintenance::class);
        class_exists(Builder::class);
        class_exists(FrameworkConfig::class);

        if (!self::Lock($tag)) {
            self::Queue($tag, $artifact);
            // the running deploy may have finished between the two steps
            if (!self::Lock($tag)) {
                self::Log("Deploy already running, queued " . self::Label($tag));
                return 0;
            }
        }

        $code = 0;
        while (true) {
            try {
                self::Execute($tag, $artifact);
            } catch (Throwable $e) {
                self::Log("FAILED: " . $e->getMessage());
                if (Maintenance::IsOn()) {
                    self::Log("Maintenance is still on, fix the problem and run: ./harmony up");
                }
                $code = 1;
                break;
            }

            $next = self::TakeQueue();
            if ($next === null) {
                break;
            }
            $tag = $next["tag"];
            $artifact = $next["artifact"];
            self::Log("Running queued deploy " . self::Label($tag));
        }

        self::Unlock();
        return $code;
    }

    private static function Label($tag)
    {
        if ($tag == "") {
            return "latest";
        }
        return $tag;
    }

    static function Execute($tag, $artifact)
    {
        $root = Utils::GetRootPath();
        self::Log("Deploy " . self::Label($tag));

        if ($tag != "" && !self::IsValidTag($tag)) {
            throw new RuntimeException("'$tag' is not a valid tag name");
        }
        if (!is_dir($root . "/.git")) {
            throw new RuntimeException("$root is not a git checkout");
        }

        self::Step("git fetch --tags --force");

        // no tag given means the newest one
        if ($tag == "") {
            $tag = self::NewestTag();
            if ($tag == "") {
                self::Log("No tags, pulling the current branch instead");
            } else {
                self::Log("Newest tag is $tag");
            }
        }

        // with the plugin on, the frontend comes from github actions unless a file was given
        if ($artifact === null && $tag != "" && Deploy::IsEnabled()) {
            $artifact = true;
        }

        $file = null;
        if ($artifact === true) {
            if ($tag == "") {
                throw new RuntimeException("--artifact without a path needs a tag, the artifact is found through the tag's commit");
            }
            $sha = trim(self::Output("git rev-list -n 1 " . escapeshellarg($tag)));
            $file = self::FetchArtifact($sha);
        } elseif (is_string($artifact)) {
            $file = realpath($artifact);
            if ($file === false) {
                throw new RuntimeException("Artifact file $artifact does not exist");
            }
        }

        if ($tag != "") {
            self::Step("git checkout --force " . escapeshellarg($tag));
        } else {
            self::Step("git pull --ff-only");
        }
        if (file_exists($root . "/.gitmodules")) {
            self::Step("git submodule update --init --recursive");
        }

        self::Step("composer install --no-dev --optimize-autoloader --no-interaction");

        if ($file !== null) {
            self::Unpack($file);
            // services run on the server, so their packages are installed here, nothing is built
            if (count(Services::GetAll()) > 0) {
                self::Step("bun install --frozen-lockfile --production", $root);
            }
        } else {
            self::BuildFrontend();
        }

        self::Migrate();
        self::RunTasks();

        // always, cron:fast waits for this too
        Bun::RestartServices();
        if (count(Services::GetAll()) > 0) {
            self::Log("Services told to restart");
        }

        $commands = Project::Json("after_deploy", []);
        if (is_array($commands)) {
            foreach ($commands as $command) {
                self::Step($command);
            }
        }

        self::Log("Deploy " . self::Label($tag) . " finished");
    }

    // version sort, so 0.10.0 comes after 0.9.0
    // a repository can have tags from before the site moved to tirian, those don't have a tirian.json
    private static function NewestTag()
    {
        $tags = trim(self::Output("git tag --sort=-v:refname"));
        if ($tags == "") {
            return "";
        }
        foreach (explode("\n", $tags) as $tag) {
            $tag = trim($tag);
            $found = Shell::Capture("git cat-file -e " . escapeshellarg($tag . ":tirian.json"), Utils::GetRootPath());
            if ($found[0] == 0) {
                return $tag;
            }
        }
        return "";
    }

    private static function BuildFrontend()
    {
        $frontend = Utils::GetRootPath() . "/frontend";
        if (!is_dir($frontend)) {
            throw new RuntimeException("No frontend folder to build");
        }

        self::Step("bun install --frozen-lockfile", Utils::GetRootPath());

        // the site is still up, so the old files have to stay
        Builder::Build(function ($line) {
            self::Log("    " . $line);
        }, true);
    }

    // pages use the new files as soon as the manifest is there, so it goes last and all at once
    // a file that's asked for too early is a 404, and browsers can hold on to that for weeks
    private static function Unpack($file)
    {
        $tar = escapeshellarg($file);
        $manifest = "public/dist/.vite/manifest.json";

        self::Step("tar -xzf " . $tar . " --exclude=" . $manifest);
        self::Step("tar -xzOf " . $tar . " " . $manifest . " > " . $manifest . ".new && mv " . $manifest . ".new " . $manifest);
    }

    // maintenance is on only while migrations run, a failure leaves it on
    private static function Migrate()
    {
        $root = Utils::GetRootPath();
        $harmony = escapeshellarg(Shell::PhpBinary()) . " harmony ";

        if (FrameworkConfig::Get("DB_HOST") == "") {
            self::Log("No database configured, skipping migrations");
            return;
        }

        $result = Shell::Capture($harmony . "db:status", $root);
        if (str_contains($result[1], "Unknown command")) {
            self::Log("This app has no db:status command, skipping migrations");
            return;
        }
        if ($result[0] != 0) {
            throw new RuntimeException("db:status failed:\n" . $result[1]);
        }

        if (!preg_match('/^(\d+) pending/m', $result[1], $match)) {
            throw new RuntimeException("Could not read the pending count from db:status:\n" . $result[1]);
        }
        $pending = (int)$match[1];
        if ($pending == 0) {
            // views can change without a migration
            self::Log("No pending migrations");
            self::Step($harmony . "db:views");
            return;
        }

        self::Log("$pending pending migration(s), maintenance on");
        Maintenance::Enable(120);
        self::Step($harmony . "db:migrate");
        Maintenance::Disable();
        self::Log("Maintenance off");
    }

    // every task with $onDeploy, in a new process since this one still has the old code
    private static function RunTasks()
    {
        if (FrameworkConfig::Get("DB_HOST") == "") {
            self::Log("No database configured, skipping deploy tasks");
            return;
        }

        $command = escapeshellarg(Shell::PhpBinary()) . " harmony deploy:tasks";
        self::Log("> " . $command);
        $result = Shell::Capture($command, Utils::GetRootPath());
        // going back to a tag with an older framework
        if (str_contains($result[1], "Unknown command")) {
            self::Log("This app has no deploy:tasks command, skipping deploy tasks");
            return;
        }
        foreach (explode("\n", $result[1]) as $line) {
            self::Log("    " . $line);
        }
        if ($result[0] != 0) {
            throw new RuntimeException("A deploy task failed");
        }
    }

    // polls github until the deploy.yml run for the commit is done, then downloads its artifact
    private static function FetchArtifact($sha)
    {
        $plugin = Deploy::Instance();
        $github = $plugin->GitHub();
        $wait = $plugin->WaitSeconds();
        $timeout = $plugin->TimeoutSeconds();

        $folder = Utils::GetStoragePath() . "/deploy";
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        $end = time() + $timeout;
        $run = null;
        while (true) {
            $run = $github->RunForSha($sha);
            if ($run === null) {
                self::Log("No deploy.yml run for " . substr($sha, 0, 8) . " yet");
            } elseif ($run["status"] == "completed") {
                if ($run["conclusion"] != "success") {
                    throw new RuntimeException("deploy.yml run " . $run["id"] . " ended with " . $run["conclusion"]);
                }
                break;
            } else {
                self::Log("deploy.yml run " . $run["id"] . " is " . $run["status"]);
            }

            if (time() >= $end) {
                throw new RuntimeException("Gave up waiting for the deploy.yml run of " . substr($sha, 0, 8));
            }
            sleep($wait);
        }

        $id = $github->ArtifactId($run["id"], self::ARTIFACT_NAME);
        if ($id === null) {
            throw new RuntimeException("Run " . $run["id"] . " has no '" . self::ARTIFACT_NAME . "' artifact");
        }

        $zip = $folder . "/artifact.zip";
        self::Log("Downloading artifact " . $id);
        $github->Download($id, $zip);

        $extract = $folder . "/extracted";
        if (is_dir($extract)) {
            self::Step("rm -rf " . escapeshellarg($extract));
        }
        mkdir($extract, 0775, true);

        $archive = new \ZipArchive();
        if ($archive->open($zip) !== true) {
            throw new RuntimeException("Could not open the downloaded artifact zip");
        }
        $archive->extractTo($extract);
        $archive->close();
        unlink($zip);

        $file = $extract . "/" . Builder::ARTIFACT;
        if (!file_exists($file)) {
            throw new RuntimeException(Builder::ARTIFACT . " is not inside the artifact");
        }
        return $file;
    }

    private static function Output($command)
    {
        $result = Shell::Capture($command, Utils::GetRootPath());
        if ($result[0] != 0) {
            throw new RuntimeException("'$command' failed:\n" . $result[1]);
        }
        return $result[1];
    }

    // runs a command, logs its output and throws when it fails
    private static function Step($command, $cwd = null)
    {
        if ($cwd === null) {
            $cwd = Utils::GetRootPath();
        }
        self::Log("> " . $command);
        $code = Shell::Run($command, $cwd, function ($line) {
            self::Log("    " . $line);
        });
        if ($code != 0) {
            throw new RuntimeException("'$command' failed with exit code $code");
        }
    }
}
