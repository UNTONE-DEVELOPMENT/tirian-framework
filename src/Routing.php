<?php

namespace Tirian;

use Bramus\Router\Router;
use ErrorException;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Throwable;
use Tirian\API\API;
use Tirian\API\Response;
use Tirian\Debug\Timings;
use Tirian\Frontend\Content;
use Tirian\Frontend\View;
use Tirian\Internals\RouteBlock;
use Tirian\Registries\Api as ApiRegistry;
use Tirian\Registries\DataControllers;
use Tirian\Registries\Views;
use Tirian\RouteExtensions\Cors;
use Tirian\Utils\Utils;

class Routing
{
    static $arguments = [];
    // pattern of the route that matched, like /example/{id}
    static $path = "";
    static $routingTiming = null;
    // routes plugins add in code: [method, path, callable, label]
    static $added = [];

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
        self::$added[] = [strtoupper($method), $path, $callable, $label];
    }

    // every route the app has: method, path, type, target and a handler
    static function Collect()
    {
        $routes = [];

        foreach (Views::GetAll() as $path => $file) {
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

        foreach (ApiRegistry::GetAll() as $path => $file) {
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

        foreach (DataControllers::GetAll() as $name => $class) {
            $ref = new ReflectionClass($class);
            $basePath = "/" . Utils::SnakeCase($name);

            foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $attrs = $method->getAttributes(API::class);
                if (empty($attrs)) {
                    continue;
                }

                $attr = $attrs[0]->newInstance();
                $path = "/api" . $basePath . "/" . ltrim($attr->path, "/");
                $path = rtrim($path, "/");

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

        foreach (self::$added as $added) {
            $path = $added[1];
            $callable = $added[2];
            $routes[] = [
                "method" => $added[0],
                "path" => $path,
                "type" => "plugin",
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

        // static routes first, so /user/new wins over /user/{id}
        usort($routes, function ($a, $b) {
            $params = substr_count($a["path"], "{") <=> substr_count($b["path"], "{");
            if ($params != 0) {
                return $params;
            }
            return strcmp($a["path"], $b["path"]);
        });
        return $routes;
    }

    static function Run()
    {
        self::$routingTiming = new Timings("routing");
        self::MergeJsonBody();

        $router = new Router();
        $router->setBasePath("");
        $method = $_SERVER['REQUEST_METHOD'] ?? "GET";

        foreach (self::Collect() as $route) {
            $handler = $route["handler"];
            $path = $route["path"];

            // bramus passes {id} values in order, Routing::$arguments has them by name
            preg_match_all('/\{(\w+)\}/', $path, $found);
            $names = $found[1];
            // on its own bramus lets a {id} run on past slashes
            $pattern = preg_replace('/\{\w+\}/', '([^/]+)', $path);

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

    // json bodies end up in $_POST and $_REQUEST like a form would, multipart is left alone
    static function MergeJsonBody()
    {
        $type = $_SERVER['CONTENT_TYPE'] ?? "";
        if (!str_contains(strtolower($type), "application/json")) {
            return;
        }

        $data = json_decode(file_get_contents("php://input"), true);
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
            echo Response::BackendError($e)->ReturnJson();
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
            echo Response::BackendError($e)->ReturnJson();
        }

        self::RestoreErrors();
        $timing->Finish();
    }

    // php warnings in api code become exceptions so they end up as -1 responses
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
