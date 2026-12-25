# Tirian Framework by UNTONE

Tirian is a PHP framework centered around simplicity, implementing features from Anthera, Osekai, and more all in one central place.

The core philosophy is to keep it simple, with plugins to extend the featureset, and allowing bodges and hacks to extend it even further in the site layer.

At the moment, the following sites are using Tirian:
- https://inex.osekai.net
- https://tirian.cc

# What it looks like

### Data & API
Each piece of "Data" (Users, Badges, etc) gets its own "DataController". A Data Controller doesn't specifically need to be for one table or piece of data, it can handle multiple, as long as it's in the same group.

They all use the same names (`Get`, `GetAll`, `GetFor`, `Create`, `Edit`, `Delete`, `SoftDelete`...) and always return a `Response`, so you know if it worked, and why if it didn't. You only write the ones you need.

`./site/DataControllers/Users.php`
```php
class Users extends DataController
{
    static function Get($id)
    {
        $rows = Connection::execSelect("SELECT ID, Name FROM Users WHERE ID = ?", "i", [$id]);
        if (count($rows) == 0) {
            return new Response(false, "User not found");
        }
        return new Response(true, "ok", $rows[0]);
    }
}
```

API routes sit on top of these, e.g. a route to get user data, `/api/users/4`:

`./site/Routes/Api/Users.php`
```php
class Users extends ApiRoutes
{
    #[API(method: 'GET', path: '{id}')]
    function Get($id)
    {
        return DataControllers\Users::Get($id);
    }
}
```

The URL comes from the folder and class name, so `Routes/Api/Profiles/Banners.php` is `/api/profiles/banners`. Views and tasks can use the same Data Controllers directly.

### Frontend
Each view is just a file in `site/Routes/Views`, e.g. the homepage is at `site/Routes/Views/Index.php`

Views can optionally start with a route block, like such:
```
<$route
permission donations.admin
rateLimit 120, 30
$>
```
... then the PHP block
```php
<?php
use Tirian\Frontend\Embed;
use Tirian\Frontend\View;
use Tirian\Plugins\Session\Session;

View::Layout("Base");
View::Script("ProfilesHome");

Embed::SetTitle("Osekai Profiles");
Embed::SetDescription(trText("Check out Osekai Profiles! Featuring stats, medals, goals, timeline, and more, for every single osu! user!"));
Embed::AddTags("profiles,user_profile,badges,graph,chart,goals");
?>
```
... then we finally get to our html
```php
<div class="profiles-home">
    <h1><?= tr("Osekai Profiles") ?></h1>
    <?php if (Session::LoggedIn()) { ?>
        <a href="/profiles/<?= Session::UserID() ?>"><?= tr("Your profile") ?></a>
    <?php } ?>
</div>
```


# Setup, usage, and more

For all of the above, please read the documentation at [https://tirian.cc](https://tirian.cc), it has in-depth explanations of every feature, plugin, frontend component, and more.
