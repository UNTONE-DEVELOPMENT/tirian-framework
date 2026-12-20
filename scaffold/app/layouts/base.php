<?php

use Tirian\Frontend\View;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>__NAME__</title>
    <?php View::EmbedTags(); ?>
    <?php View::Asset(); ?>
</head>
<body>
<?= View::$currentContent ?>
</body>
</html>
