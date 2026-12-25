<?php

namespace Tirian;

use RuntimeException;
use Tirian\Plugins\Session\Session;

// where permissions come from is up to the providers
// HasPermission in frontend/src/utils/permissions.js matches the same way, change both
class Permissions
{
    private static $providers = [];
    // user id => groups, only for this request
    private static $groups = [];

    static function AddProvider($provider)
    {
        if (!($provider instanceof PermissionProvider)) {
            throw new RuntimeException("Permissions::AddProvider needs an instance of a class extending Tirian\\PermissionProvider");
        }
        self::$providers[] = $provider;
        self::$groups = [];
    }

    // the logged in user when no id is given, $default is for when nothing says anything about it
    static function Has($permission, $default = false, $userId = null)
    {
        if (count(self::$providers) == 0) {
            throw new RuntimeException("Permissions need a provider, enable the Roles plugin or call Permissions::AddProvider() in boot");
        }

        if ($userId === null) {
            $userId = Session::UserID();
        }
        if ($userId === null) {
            return $default;
        }

        $groups = self::GroupsFor($userId);
        foreach ($groups as $group) {
            if (self::InList($permission, $group["Blocked"]) && !self::InList($permission, $group["Allowed"])) {
                return false;
            }
        }
        foreach ($groups as $group) {
            if (self::InList($permission, $group["Allowed"])) {
                return true;
            }
        }
        return $default;
    }

    // like Has, but blocks don't count. for who someone is, like a moderator who's muted right now
    static function Granted($permission, $userId)
    {
        foreach (self::GroupsFor($userId) as $group) {
            if (self::InList($permission, $group["Allowed"])) {
                return true;
            }
        }
        return false;
    }

    // call this after changing what a user can do, so the rest of the request knows
    static function Forget($userId)
    {
        unset(self::$groups[(int)$userId]);
    }

    // the logged in user's groups for the js side, null when there's nobody or nothing to ask
    static function ForPage()
    {
        // the token is empty when logged out, and on noSession routes where the session can't be used
        if (count(self::$providers) == 0 || Session::MetaToken() == "") {
            return null;
        }
        return self::GroupsFor(Session::UserID());
    }

    private static function GroupsFor($userId)
    {
        $userId = (int)$userId;
        if (!isset(self::$groups[$userId])) {
            $groups = [];
            foreach (self::$providers as $provider) {
                $groups = array_merge($groups, $provider->For($userId));
            }
            self::$groups[$userId] = $groups;
        }
        return self::$groups[$userId];
    }

    private static function InList($permission, $list)
    {
        $parts = explode(".", $permission);
        foreach ($list as $entry) {
            if (self::Matches(explode(".", $entry), $parts)) {
                return true;
            }
        }
        return false;
    }

    // * is one part, or everything under it when it's last (post.*, *.delete, *.*)
    // a permission also covers its parents, so admin.restrict.semi passes a check for admin.restrict
    private static function Matches($split, $parts)
    {
        for ($i = 0; $i < count($split); $i++) {
            if ($i >= count($parts)) {
                return true;
            }
            if ($split[$i] === "*" && $i == count($split) - 1) {
                return true;
            }
            if ($split[$i] !== "*" && $split[$i] !== $parts[$i]) {
                return false;
            }
        }
        return count($split) == count($parts);
    }
}
