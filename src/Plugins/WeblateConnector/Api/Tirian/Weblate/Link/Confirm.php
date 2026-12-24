<$route
cors *
rateLimit 30, 60
$>
<?php

use Tirian\Plugins\WeblateConnector\WeblateLinks;

// called by the bridge from weblate, the code is what says who this is
return WeblateLinks::Confirm($_POST['code'] ?? null, $_POST['token'] ?? null, $_POST['username'] ?? null);
