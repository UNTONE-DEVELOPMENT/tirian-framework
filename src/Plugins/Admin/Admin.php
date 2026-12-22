<?php

namespace Tirian\Plugins\Admin;

use RuntimeException;
use Tirian\Frontend\Vite;
use Tirian\Maintenance;
use Tirian\Plugin;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Layouts;
use Tirian\Registries\RouteExtensions;
use Tirian\Registries\Views;

// /tirian/admin: tasks, services and whatever pages other plugins or the site add
class Admin extends Plugin
{
    const PATH = "/tirian/admin";
    // other plugins put theirs next to it, like /api/tirian_admin_errors
    const API_PATH = "/api/tirian_admin";

    // path => title, in the order they were added
    private static $pages = [
        self::PATH => "Overview",
        self::PATH . "/tasks" => "Tasks",
        self::PATH . "/services" => "Services",
    ];

    function Register()
    {
        $provider = $this->Option("provider");
        if (!is_string($provider) || !is_subclass_of($provider, AdminProvider::class)) {
            throw new RuntimeException("Admin needs a 'provider' option, a class extending Tirian\\Plugins\\Admin\\AdminProvider");
        }

        $this->AddRoot(Views::class, __DIR__ . "/Views");
        $this->AddRoot(Layouts::class, __DIR__ . "/Layouts");
        $this->AddRoot(DataControllers::class, __DIR__ . "/DataControllers", "Tirian\\Plugins\\Admin\\DataControllers");
        $this->AddRoot(RouteExtensions::class, __DIR__ . "/RouteExtensions", "Tirian\\Plugins\\Admin\\RouteExtensions");
        Vite::AddEntry("tirian-admin", "admin/index.js");

        // maintenance can be turned off from here, so it can't lock the admin out
        if (PHP_SAPI != "cli" && $this->IsAdminRequest()) {
            Maintenance::Bypass();
        }
    }

    private function IsAdminRequest()
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? "/", PHP_URL_PATH);
        if (!is_string($path)) {
            return false;
        }
        if ($path == self::PATH) {
            return true;
        }
        return str_starts_with($path, self::PATH . "/") || str_starts_with($path, self::API_PATH);
    }

    static function CanAccess()
    {
        $provider = self::Instance()->Option("provider");
        $instance = new $provider();
        return $instance->CanAccess() === true;
    }

    // adds a link to the sidebar, the page itself is a normal view with the tirianAdmin route key
    // fine to call when the admin isn't enabled
    static function AddPage($title, $path)
    {
        self::$pages[$path] = $title;
    }

    static function Pages()
    {
        return self::$pages;
    }
}
