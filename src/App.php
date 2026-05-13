<?php

namespace Tirian;

class App
{
    function Run() {
        $router = new Routing();
        $router->Run();
    }
    function Cli() {
        echo "Welcome to Tirian Framework\n";
    }
}