<?php
$code = http_response_code();
$text = \Tirian\Frontend\View::StatusText($code);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($code) ?> <?= e($text) ?></title>
    <style>
        body { margin: 0; font-family: sans-serif; background: #111; color: #ddd; display: flex; height: 100vh; align-items: center; justify-content: center; flex-direction: column; }
        h1 { font-size: 64px; margin: 0; }
        p { margin: 8px 0 0; color: #888; }
    </style>
</head>
<body>
<h1><?= e($code) ?></h1>
<p><?= e($text) ?></p>
</body>
</html>
