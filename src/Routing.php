<?php

namespace Tirian;

use ErrorException;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Throwable;
use Tirian\API\API;
use Tirian\API\Response;
use Tirian\Config\FrameworkConfig;
use Tirian\Data\DataController;
use Tirian\Debug\Timings;
use Tirian\Frontend\Content;
use Tirian\Frontend\ServiceWorker;
use Tirian\Frontend\View;
use Tirian\Frontend\Vite;
use Tirian\Internals\RouteBlock;
use Tirian\Internals\Router;
use Tirian\Registries\Api as ApiRegistry;
use Tirian\Registries\ApiRoutes;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Views;
use Tirian\RouteExtensions\Cors;
use Tirian\Utils\Utils;

class Routing
{
    // where DoRequestWithFile puts everything but the files, requests.js has the same name
    const JSON_FIELD = "__json";

    static $arguments = [];
    // pattern of the route that matched, like /example/{id}
    static $path = "";
    static $routingTiming = null;
    // routes added in code: [method, path, callable, label, type]
    static $added = [];
    // other hosts from AddHost: patterns, name and shared
    static $hosts = [];
    // the name of the one this request is for, null is the site itself
    static $host = null;
    // its {name} parts
    static $hostArguments = [];

    static function IsApi()
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? "/", PHP_URL_PATH);
        return $path == "/api" || str_starts_with($path, "/api/");
    }

    // route name for View::$name: "/" is index, /foo/bar is foo.bar
    static function NameFor($path)
    {
        if ($path == "/") {
            return "index";
        }
        return str_replace("/", ".", trim($path, "/"));
    }

    // plugins call this in Register(), the callable echoes the response
    static function AddRoute($method, $path, $callable, $label = "plugin")
    {
        self::CheckPath($path, $label);
        self::$added[] = [strtoupper($method), $path, $callable, $label, "plugin"];
    }

    // for boot.php, like AddRedirect("/old/{id}", "/new/{id}")
    // $to can also be a function, it gets the {name} values and returns where to go, null is a 404
    static function AddRedirect($from, $to, $code = 302)
    {
        $label = "function";
        if (is_string($to)) {
            $label = "to " . $to;
        }
        self::CheckPath($from, $label);
        self::$added[] = ["GET", $from, function () use ($to, $code) {
            self::HandleRedirect($to, $code);
        }, $label, "redirect"];
    }

    // for boot.php, like AddHost("{shop}.example.com", "Shop"). the host then only has the routes in site/Routes/Hosts/Shop
    // $patterns can be a list, {name} is one part of the host and ports don't count
    // $shared are paths of the site it has too, like ["/api/search"]
    static function AddHost($patterns, $name, $shared = [])
    {
        self::$hosts[] = ["patterns" => (array)$patterns, "name" => $name, "shared" => $shared];
    }

    // which one a Host header is for, null when it's the site
    static function FindHost($header)
    {
        $header = rtrim(strtolower(preg_replace('/:\d+$/', '', $header)), ".");
        // the site's own address always stays the site, whatever the patterns say
        if ($header == "" || $header == strtolower((string)parse_url(FrameworkConfig::Get("URL"), PHP_URL_HOST))) {
            return null;
        }
        foreach (self::$hosts as $host) {
            foreach ($host["patterns"] as $pattern) {
                $pattern = strtolower(preg_replace('/:\d+$/', '', $pattern));
                preg_match_all('/\{(\w+)\}/', $pattern, $names);
                $regex = preg_replace('/\\\{\w+\\\}/', '([^.]+)', preg_quote($pattern, "#"));
                if (!preg_match("#^" . $regex . "$#D", $header, $values)) {
                    continue;
                }
                $host["arguments"] = array_combine($names[1], array_slice($values, 1));
                return $host;
            }
        }
        return null;
    }

    private static function HostFolder($host)
    {
        return Utils::GetRoutesPath() . "/Hosts/" . $host["name"];
    }

    // paths written in code aren't regexes, a (.*) would never match
    private static function CheckPath($path, $where)
    {
        $fixed = preg_replace('/\{\w+\*?\}/', '', $path);
        if (strpbrk($fixed, "()[]*") !== false) {
            throw new RuntimeException("Route $path ($where) looks like a regex, use {name} for one part of the url or {name*} for the rest of it");
        }
    }

    private static function ViewRoutes($views)
    {
        $routes = [];
        foreach ($views as $path => $file) {
            if (!Views::IsRouted($path)) {
                continue;
            }
            $routes[] = [
                "method" => "GET",
                "path" => $path,
                "type" => "view",
                "target" => $file,
                "block" => function () use ($file) {
                    return RouteBlock::Load($file);
                },
                "handler" => function () use ($path, $file) {
                    self::HandleView($path, $file);
                },
            ];
        }
        return $routes;
    }

    private static function ApiRoutes($files)
    {
        $routes = [];
        foreach ($files as $path => $file) {
            if (!ApiRegistry::IsRouted($path)) {
                continue;
            }
            $routes[] = [
                "method" => "POST",
                "path" => $path,
                "type" => "api",
                "target" => $file,
                "block" => function () use ($file) {
                    return RouteBlock::Load($file);
                },
                "handler" => function () use ($path, $file) {
                    self::HandleApi($path, $file);
                },
            ];
        }
        return $routes;
    }

    // every #[API] method of these, name => class
    private static function ClassRoutes($classes)
    {
        $routes = [];
        foreach ($classes as $name => $class) {
            $ref = new ReflectionClass($class);
            $onlyData = is_subclass_of($class, DataController::class);
            // Profiles.Banners is /profiles/banners
            $basePath = "/" . str_replace(".", "/", Utils::SnakeCase($name));
            if (!$onlyData && $class::$path != "") {
                $basePath = "/" . trim($class::$path, "/");
            }

            foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $attrs = $method->getAttributes(API::class);
                if (empty($attrs)) {
                    continue;
                }
                if ($onlyData) {
                    throw new RuntimeException("$class::" . $method->getName() . " can't be a route, those go in site/Routes/Api now");
                }
                if (strtolower($method->getName()) == "scrubuser") {
                    throw new RuntimeException("$class::ScrubUser can't be a route, it deletes everything a user has");
                }

                $attr = $attrs[0]->newInstance();
                $path = "/api" . $basePath . "/" . ltrim($attr->path, "/");
                $path = rtrim($path, "/");
                self::CheckPath($path, $class . "::" . $method->getName());

                $routes[] = [
                    "method" => strtoupper($attr->method),
                    "path" => $path,
                    "type" => "data",
                    "target" => $class . "::" . $method->getName(),
                    "block" => function () use ($attr, $class, $method) {
                        return RouteBlock::FromArray($attr->route, $class . "::" . $method->getName());
                    },
                    "handler" => function () use ($path, $class, $method, $attr) {
                        self::HandleData($path, $class, $method, $attr);
                    },
                ];
            }
        }
        return $routes;
    }

    // every route a host from AddHost has: the ones in its folder and the shared ones
    static function CollectHost($host)
    {
        $folder = self::HostFolder($host);
        if (!is_dir($folder)) {
            throw new RuntimeException("Host " . $host["name"] . " has no routes, expected a folder at " . $folder);
        }

        $routes = array_merge(self::ViewRoutes(Views::In($folder . "/Views")), self::ApiRoutes(ApiRegistry::In($folder . "/Api")));
        $routes = array_merge($routes, self::ClassRoutes(ApiRoutes::In($folder . "/Api", "Site\\Routes\\Hosts\\" . str_replace("/", "\\", $host["name"]) . "\\Api")));
        $missing = $host["shared"];
        foreach (self::Collect() as $route) {
            if (in_array($route["path"], $host["shared"])) {
                $routes[] = $route;
                $missing = array_diff($missing, [$route["path"]]);
            }
        }
        if (count($missing) > 0) {
            throw new RuntimeException("Host " . $host["name"] . " shares routes the site doesn't have: " . implode(", ", $missing));
        }
        return self::Sort($routes);
    }

    // every route the app has: method, path, type, target and a handler
    static function Collect()
    {
        $routes = self::ViewRoutes(Views::GetAll());

        foreach (Content::All() as $path => $page) {
            if (Views::Has($path) && Views::IsRouted($path)) {
                throw new RuntimeException("Content file " . $page["file"] . " and view " . Views::Get($path) . " both want the route $path");
            }

            $view = $page["view"];
            $routes[] = [
                "method" => "GET",
                "path" => $path,
                "type" => "content",
                "target" => $page["file"],
                "block" => function () use ($view) {
                    return RouteBlock::Load(Content::ViewFile($view));
                },
                "handler" => function () use ($path, $view) {
                    self::HandleContent($path, $view);
                },
            ];
        }

        $routes = array_merge($routes, self::ApiRoutes(ApiRegistry::GetAll()));

        $routes = array_merge($routes, self::ClassRoutes(ApiRoutes::GetAll()), self::ClassRoutes(DataControllers::GetAll()));

        if (ServiceWorker::Exists()) {
            $routes[] = [
                "method" => "GET",
                "path" => "/sw.js",
                "type" => "frontend",
                "target" => Vite::Dir() . "/src/sw.js",
                "block" => function () {
                    return new RouteBlock();
                },
                "handler" => function () {
                    self::$path = "/sw.js";
                    View::$name = self::NameFor("/sw.js");
                    ServiceWorker::Serve();
                },
            ];
        }

        foreach (self::$added as $added) {
            $path = $added[1];
            $callable = $added[2];
            $routes[] = [
                "method" => $added[0],
                "path" => $path,
                "type" => $added[4],
                "target" => $added[3],
                "block" => function () {
                    return new RouteBlock();
                },
                "handler" => function () use ($path, $callable) {
                    self::$path = $path;
                    View::$name = self::NameFor($path);
                    $callable();
                },
            ];
        }

        return self::Sort($routes);
    }

    private static function Sort($routes)
    {
        foreach ($routes as $route) {
            $catchAll = strpos($route["path"], "*}");
            if ($catchAll !== false && $catchAll != strlen($route["path"]) - 2) {
                throw new RuntimeException("Route " . $route["path"] . " (" . $route["target"] . ") has something after its {name*}, that has to be the last part");
            }
        }

        usort($routes, function ($a, $b) {
            return self::ComparePaths($a["path"], $b["path"]);
        });
        return $routes;
    }

    // static routes first, so /user/new wins over /user/{id}. catch-alls like /wiki/{path*} go last
    private static function ComparePaths($a, $b)
    {
        $catchAll = str_ends_with($a, "*}") <=> str_ends_with($b, "*}");
        if ($catchAll != 0) {
            return $catchAll;
        }

        // between two catch-alls the one with more fixed text wins
        if (str_ends_with($a, "*}")) {
            $fixed = self::FixedLength($b) <=> self::FixedLength($a);
            if ($fixed != 0) {
                return $fixed;
            }
        }

        $params = substr_count($a, "{") <=> substr_count($b, "{");
        if ($params != 0) {
            return $params;
        }
        return strcmp($a, $b);
    }

    // how much of a path isn't parameters
    private static function FixedLength($path)
    {
        return strlen(preg_replace('/\{\w+\*?\}/', '', $path));
    }

    // {id} is one part of the url, {path*} is the rest of it, anything else is matched as written
    private static function PatternFor($path)
    {
        $pattern = "";
        foreach (preg_split('/(\{\w+\*?\})/', $path, -1, PREG_SPLIT_DELIM_CAPTURE) as $piece) {
            if (!preg_match('/^\{\w+\*?\}$/', $piece)) {
                $pattern .= preg_quote($piece, "#");
                continue;
            }
            if (str_ends_with($piece, "*}")) {
                $pattern .= "(.+)";
                continue;
            }
            // on its own bramus lets a {id} run on past slashes
            $pattern .= "([^/]+)";
        }
        return $pattern;
    }

    static function Run()
    {
        self::$routingTiming = new Timings("routing");
        self::MergeJsonBody();

        $router = new Router();
        $router->setBasePath("");
        $method = $_SERVER['REQUEST_METHOD'] ?? "GET";

        $timing = new Timings("routing files");
        $host = self::FindHost($_SERVER['HTTP_HOST'] ?? "");
        if ($host === null) {
            $routes = self::Collect();
        } else {
            self::$host = $host["name"];
            self::$hostArguments = $host["arguments"];
            $routes = self::CollectHost($host);
            // so its own *404.php is the one that's used
            Views::AddRoot(self::HostFolder($host) . "/Views", $host["name"]);
        }
        $timing->Finish();

        foreach ($routes as $route) {
            $handler = $route["handler"];
            $path = $route["path"];

            // bramus passes {id} values in order, Routing::$arguments has them by name
            preg_match_all('/\{(\w+)\*?\}/', $path, $found);
            $names = $found[1];
            $pattern = self::PatternFor($path);

            if ($method == "OPTIONS") {
                $router->match("OPTIONS", $pattern, function () use ($route) {
                    self::HandlePreflight($route);
                });
                continue;
            }

            $router->match($route["method"], $pattern, function (...$values) use ($handler, $names) {
                self::$arguments = array_combine($names, $values);
                self::$routingTiming->Finish();
                $handler();
            });
        }

        $router->set404(function () {
            self::$routingTiming->Finish();
            echo View::Status(404);
        });

        $router->run();
    }

    // browsers ask with OPTIONS before some cross site requests, only routes with cors say yes
    static function HandlePreflight($route)
    {
        self::$routingTiming->Finish();
        self::$path = $route["path"];

        foreach ($route["block"]()->entries as $entry) {
            if ($entry[0] == "cors") {
                (new Cors())->Before($entry[1]);
                http_response_code(204);
                return;
            }
        }
        http_response_code(405);
    }

    // json ends up in $_POST and $_REQUEST like a form would, the whole body or the field DoRequestWithFile puts next to files
    static function MergeJsonBody()
    {
        $type = strtolower($_SERVER['CONTENT_TYPE'] ?? "");
        if (str_contains($type, "application/json")) {
            $json = file_get_contents("php://input");
        } else if (str_contains($type, "multipart/form-data")) {
            $json = $_POST[self::JSON_FIELD] ?? "";
            unset($_POST[self::JSON_FIELD], $_REQUEST[self::JSON_FIELD]);
        } else {
            return;
        }
        if (!is_string($json)) {
            return;
        }

        $data = json_decode($json, true);
        if (!is_array($data)) {
            return;
        }
        $_POST = array_merge($_POST, $data);
        $_REQUEST = array_merge($_REQUEST, $data);
    }

    static function HandleView($path, $file)
    {
        self::$path = $path;
        View::$name = Views::NameOf($file);

        $block = RouteBlock::Load($file);
        echo View::Render($file, $block);
    }

    // the wrapper view renders the file, its route block applies to every page of the folder
    static function HandleContent($path, $view)
    {
        self::$path = $path;
        View::$name = ltrim(trim($view, "/"), "*");
        Content::Load($path);

        $file = Content::ViewFile($view);
        $block = RouteBlock::Load($file);
        echo View::Render($file, $block);
    }

    private static function HandleRedirect($to, $code)
    {
        try {
            if (is_string($to)) {
                $url = self::RedirectUrl($to);
            } else {
                $url = $to(...array_values(self::$arguments));
            }
        } catch (ViewStop $stop) {
            echo $stop->Send();
            return;
        }

        if ($url === null) {
            echo View::Status(404);
            return;
        }
        $stop = new ViewStop($code, $url);
        echo $stop->Send();
    }

    // fills in the {name} parts, and the query string goes along
    private static function RedirectUrl($to)
    {
        $url = $to;
        foreach (self::$arguments as $name => $value) {
            // slashes stay, {path*} can have them
            $value = str_replace("%2F", "/", rawurlencode($value));
            $url = str_replace(["{" . $name . "}", "{" . $name . "*}"], $value, $url);
        }
        // a value with slashes in front would make it //another.site
        if (str_starts_with($to, "/")) {
            $url = "/" . ltrim($url, "/");
        }

        $query = $_SERVER["QUERY_STRING"] ?? "";
        if ($query == "") {
            return $url;
        }
        if (str_contains($url, "?")) {
            return $url . "&" . $query;
        }
        return $url . "?" . $query;
    }

    static function HandleApi($path, $file)
    {
        self::$path = $path;
        View::$name = self::NameFor($path);

        $block = RouteBlock::Load($file);
        $level = ob_get_level();
        $timing = new Timings("api " . $path);
        self::CatchErrors();

        try {
            $block->Run();

            ob_start();
            $result = self::IncludeFile($file);
            $content = ob_get_clean();

            if ($block->header != "" && str_starts_with($content, $block->header)) {
                $content = substr($content, strlen($block->header));
            }

            // api files can also return a Response or an array
            if ($result instanceof Response || is_array($result)) {
                $content = Response::Output($result);
            }
            echo $content;
        } catch (ViewStop $stop) {
            self::CleanBuffers($level);
            echo $stop->Send();
        } catch (Throwable $e) {
            self::CleanBuffers($level);
            echo self::Crash($e);
        }

        self::RestoreErrors();
        $timing->Finish();
    }

    static function HandleData($path, $class, $method, $attr)
    {
        self::$path = $path;
        View::$name = self::NameFor($path);

        $level = ob_get_level();
        $timing = new Timings("api " . $path);
        self::CatchErrors();

        try {
            $block = RouteBlock::FromArray($attr->route, $class . "::" . $method->getName());
            $block->Run();

            $instance = new $class();
            ob_start();
            $result = $method->invoke($instance, ...array_values(self::$arguments));
            $echoed = ob_get_clean();

            if ($result instanceof Response || is_array($result)) {
                echo Response::Output($result);
            } else {
                echo $echoed . Response::Output($result);
            }
        } catch (ViewStop $stop) {
            self::CleanBuffers($level);
            echo $stop->Send();
        } catch (Throwable $e) {
            self::CleanBuffers($level);
            echo self::Crash($e);
        }

        self::RestoreErrors();
        $timing->Finish();
    }

    // php warnings in api code become exceptions so they end up as system_error responses
    private static function CatchErrors()
    {
        set_error_handler(function ($errno, $errstr, $errfile, $errline) {
            if (!(error_reporting() & $errno)) {
                return false;
            }
            throw new ErrorException($errstr, $errno, $errno, $errfile, $errline);
        });
    }

    private static function RestoreErrors()
    {
        restore_error_handler();
    }

    private static function Crash($e)
    {
        if (!headers_sent() && Response::HasAlerts()) {
            http_response_code(500);
            header("Cache-Control: no-store");
        }
        return Response::BackendError($e)->ReturnJson();
    }

    private static function CleanBuffers($level)
    {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }

    private static function IncludeFile($__file)
    {
        return include $__file;
    }
}
