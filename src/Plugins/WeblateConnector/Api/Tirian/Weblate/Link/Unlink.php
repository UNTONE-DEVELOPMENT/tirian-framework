<$route
rateLimit 20, 60
sameOrigin
requireLogin
csrf
$>
<?php

use Tirian\Plugins\WeblateConnector\WeblateLinks;

return WeblateLinks::Unlink();
