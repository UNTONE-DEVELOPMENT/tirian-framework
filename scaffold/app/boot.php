<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Tirian\App;

// shared by public/index.php and harmony
$app = new App();

return $app;
