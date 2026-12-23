<?php

namespace Tirian\Plugins\Roles;

use RuntimeException;
use Tirian\Database\Connection;
use Tirian\PermissionProvider;

class RolesProvider extends PermissionProvider
{
    function For($userId)
    {
        // never cached, a ban has to work right away
        $rows = Connection::execSelect(
            "SELECT Tirian_Roles.`Key`, Tirian_Roles.Permissions, Tirian_Roles.Blocked_Permissions
            FROM Tirian_Role_Assignments
            JOIN Tirian_Roles ON Tirian_Roles.ID = Tirian_Role_Assignments.Role_ID
            WHERE Tirian_Role_Assignments.User_ID = ?
            ORDER BY Tirian_Roles.ID",
            "i",
            [$userId]
        );

        $groups = [];
        foreach ($rows as $row) {
            $groups[] = [
                "Allowed" => $this->ReadList($row, "Permissions"),
                "Blocked" => $this->ReadList($row, "Blocked_Permissions"),
            ];
        }
        return $groups;
    }

    // these are written by hand, a broken one can't just turn into a role that blocks nothing
    private function ReadList($row, $column)
    {
        $list = json_decode($row[$column], true);
        if (!is_array($list) || !array_is_list($list)) {
            throw new RuntimeException("$column of the role '" . $row["Key"] . "' has to be a json list, like [\"medal.*\"]");
        }
        return $list;
    }
}
