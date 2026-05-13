<?php

namespace Tirian;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tirian\Internals\Router;

class Routing
{
    static $arguments = [];
    static function GetPathFromFile($file) {
        $path = str_replace(Utils::GetAppPath(), "", $file);
        $path = str_replace("/views", "", $path);
        $path = str_replace(".php", "", $path);
        $path = str_replace(".", "/", $path);
        return $path;
    }
    public function Run()
    {
        $router = new Router();

        $frontendRoot = Utils::GetAppPath() . "/views";
        $frontend = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($frontendRoot, FilesystemIterator::SKIP_DOTS)
        );
        $apiRoot = Utils::GetAppPath() . "/api";
        $api = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($apiRoot, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($frontend as $file) {
            $path = self::GetPathFromFile($file);
            $router->get($path, function ($args) use ($file) {
                self::$arguments = $args;
                require $file; // TODO: templating stuff
            });
        }
        foreach ($api as $file) {
            $path = self::GetPathFromFile($file);
            $router->post($path, function ($args) use ($file) {
                self::$arguments = $args;
                require $file; // TODO: this should be an "API" class or something
            });
        }

        $router->run();
    }
}