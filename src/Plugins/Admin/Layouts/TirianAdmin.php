<?php

use Tirian\Config\Project;
use Tirian\Frontend\Assets;
use Tirian\Frontend\View;
use Tirian\Plugins\Admin\Admin;
use Tirian\Plugins\ErrorCollector\ErrorCollector;
use Tirian\Plugins\Session\Session;
use Tirian\Routing;

$pages = Admin::Pages();
$title = $pages[Routing::$path] ?? "Admin";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="<?= e(Session::MetaToken()) ?>">
    <title><?= e($title) ?> - <?= e(Project::Name()) ?></title>
    <?php if (ErrorCollector::IsEnabled()) {
        echo ErrorCollector::ScriptTag();
    } ?>
    <?= Assets::EntryTags("tirian-admin", View::$name) ?>
</head>
<body class="admin">
<nav class="admin__sidebar">
    <a class="admin__site" href="/"><?= e(Project::Name()) ?></a>
    <?php foreach ($pages as $path => $name) {
        $class = "admin__link";
        if ($path == Routing::$path) {
            $class .= " admin__link-active";
        }
        ?>
        <a class="<?= $class ?>" href="<?= e($path) ?>"><?= e($name) ?></a>
    <?php } ?>
</nav>
<main class="admin__content">
    <h1><?= e($title) ?></h1>
    <?= View::$currentContent ?>
</main>
</body>
</html>
