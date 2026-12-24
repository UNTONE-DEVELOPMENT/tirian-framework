<?php

use Tirian\Frontend\Embed;
use Tirian\Frontend\View;
use Tirian\Plugins\WeblateConnector\WeblateConnector;

// translator tooling, kept in english like the admin pages
View::Layout("TirianTranslate");
$name = WeblateConnector::SiteName();
Embed::SetTitle($name . " • Translate");
Embed::SetDescription("Translate " . $name . " with Weblate and the site side by side");
View::PageData("tirian-translate", WeblateConnector::TranslatePageData());
?>
<div class="translate-page" id="translate-page"></div>
