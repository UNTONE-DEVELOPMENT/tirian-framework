<?php

// router script for php -S, real files in public/ are served as they are, the rest goes to index.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = $_SERVER['DOCUMENT_ROOT'] . $path;

if ($path != "/" && is_file($file) && !str_ends_with($file, ".php")) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = "/index.php";
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . "/index.php";
require $_SERVER['DOCUMENT_ROOT'] . "/index.php";
