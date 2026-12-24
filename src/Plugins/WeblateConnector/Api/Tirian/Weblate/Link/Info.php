<$route
cors *
rateLimit 30, 60
$>
<?php

use Tirian\Plugins\WeblateConnector\WeblateLinks;

// called by the bridge from weblate, the code is what says who this is
return WeblateLinks::Info($_POST['code'] ?? null);
