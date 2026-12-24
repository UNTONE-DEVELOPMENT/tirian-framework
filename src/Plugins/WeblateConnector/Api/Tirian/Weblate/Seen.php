<$route
rateLimit 60, 60
$>
<?php

use Tirian\Plugins\Session\RouteExtensions\SameOrigin;
use Tirian\Plugins\WeblateConnector\Translate;

// not a route key, those are only there with the Session plugin on
(new SameOrigin())->Before([]);

return Translate::RecordSeen($_POST['path'] ?? null, $_POST['ids'] ?? null);
