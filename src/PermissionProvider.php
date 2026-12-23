<?php

namespace Tirian;

// says what a user is and isn't allowed to do, the Roles plugin has one and a site can add its own
abstract class PermissionProvider
{
    // a list of groups like ["Allowed" => ["medal.*"], "Blocked" => []], [] when there's nothing for them
    // a group's own Allowed makes holes in its own Blocked, so give every role its own group
    abstract function For($userId);
}
