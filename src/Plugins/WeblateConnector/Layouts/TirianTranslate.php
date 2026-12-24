<?php

use Tirian\Frontend\Assets;
use Tirian\Frontend\Embed;
use Tirian\Frontend\View;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="darkreader-lock">
    <title><?= e(Embed::$title) ?></title>
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <?php View::EmbedTags(); ?>
    <?= Assets::EntryTags("tirian-translate") ?>
</head>
<body>
<?= View::$currentContent ?>
</body>
</html>
