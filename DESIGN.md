# Tirian spec

Tirian is a small PHP framework (`tirian-framework/`, namespace `Tirian\`, PSR-4 `src/`) that five existing sites will be ported onto. `tirian-example/` is a site that uses it through a composer path repo (`vendor/tirian/framework` is a symlink to `../tirian-framework`). 

Guiding rule: **as little code in the app as possible, as much extendability as possible.** If a site would have to write something to get normal behaviour, it belongs in core.

## Code style (strict)

- Match the existing Tirian files 1:1: 4-space indent, `static` PascalCase methods (`View::Render`, `Utils::GetAppPath`), braces on the next line for classes and methods.
- Readability over fewer lines. Explicit `if` blocks, no compact ternaries, no clever one-liners.
- Comments: minimal, all lowercase, short, human. No docblocks unless needed.
- Raw SQL inline where it's used. No ORM, no query builder.
- Plain JavaScript (no TypeScript), ES modules. No comments in CSS unless something is very hacky.
- Prefer static classes, matching the existing sites.
- No git commits.
- PHP >= 8.1.

## Project layout of a site

```
tirian.json              committed project settings (required, may be just {"name": "..."})
.env                     secrets / per-environment values
harmony                  CLI entry (php)
public/index.php         web entry, the only web root
app/views/               file-routed pages
app/api/                 file-routed api endpoints (POST)
app/layouts/             layouts
database/migrations/     phinx migrations
database/seeds/          phinx seeds
database/schema.php      schema snapshot for db:generate
src/                     App\ namespace (composer psr-4)
src/AppConfig.php        optional, autodiscovered
src/DataControllers/     attribute-routed api classes
src/RouteExtensions/     site route extensions
src/Tasks/               tasks (recursive, dot names)
src/Views/               db views
src/TirianExt/           TirianExt\ overrides of framework registry entries
frontend/                vite + npm, depends on "tirian" npm package
storage/                 runtime files (maintenance flag, logs, locks), gitignored
```

## Boot (h2)

Plugins are enabled in code. Boot is plain PHP so sites can bodge. CLI and web share the same app setup; put shared setup in `app/boot.php` required by both `public/index.php` and `harmony`.

```php
$app = new App();                       // loads .env, tirian.json, AppConfig, framework config
$app->Enable(Session::class);
$app->Enable(OauthLogin::class, [
    'provider' => 'untone',
    'on_login' => [\App\Auth::class, 'OnLogin'],
]);
if (Session::UserID() == 1) {
    Maintenance::Bypass();
}
$app->Run();                            // maintenance check happens HERE, then routing
```

- `Enable($class, $options)` registers the plugin globally (routes, migrations roots, tasks, config keys, route extensions). Plugin settings also come from `tirian.json` under `plugins.<name>`; `Enable` options override JSON.
- A plugin configured in `tirian.json` but never enabled → warning in `harmony env:check`.
- Calling a disabled plugin's API (e.g. `Session::UserID()` when Session isn't enabled) throws a clear "Session plugin not enabled" error.
- CLI always loads everything.
- Base class `Tirian\Plugin` with hooks like `Register()` (global registration) and per-request work kept lazy.

## Registries

One `FileRegistry` base class replaces `ClassRegistry`/`BasicRegistry`. Static per subclass.

- Holds a list of roots. Framework root always at the bottom. `SetRoot($path, $namespace = null)` replaces all site roots above framework; `AddRoot($path, $namespace = null)` stacks on top. Later roots win.
- Order: framework → plugin `Add()` entries → `TirianExt` → site roots.
- `Add($key, $value)` for manual, non-file entries (plugins).
- `Get`, `GetAll`, `Has`.
- Subclasses decide how a file becomes an entry (`Entry($file, $root)`) and whether scanning is recursive.
  - `Views`, `Api`: recursive, key = route path, value = file path.
  - `Layouts`: key = name (`base`), value = file path.
  - `Tasks`, `Views`: recursive, key = dotted path (`Single.PortfolioKeys`), value = full class name.
  - `DataControllers`, `HarmonyCommands`, `RouteExtensions`: one level, key = class basename (or extension `$key`), value = full class name. Class roots carry their namespace explicitly (no guessing).
- `src/` maps to `App\` (matches composer).
- Migrations roots also go through a registry (plugins add folders).

## Routing

- Views: `app/views/foo/bar.php` and `app/views/foo.bar.php` → `/foo/bar`. `index.php` → `/`. `{id}` segments are params. Any part starting with `*` is not routed (`*404.php`, `*maintenance.php`).
- Views are GET (and HEAD). `app/api/` files are POST and live under `/api/...`. DataController routes live under `/api/<controller path>/...`.
- Fix existing bugs: views were wrongly prefixed with `/api`; remove debug `echo $fullPath`; `BasicRegistry` isset bug; namespace mismatch.
- Params available as `Routing::$arguments`.
- Request body: if JSON, merge into `$_POST`/`$_REQUEST`; multipart/form passes through untouched.
- Global 404 page: `app/views/*404.php` (framework default if missing).

## Route blocks

Views and api files may start with a route block. It must be the very first bytes of the file (no BOM/whitespace) or it's a loud error.

```
<$route
rateLimit 20, 60
requireLogin
$>
<?php
View::Layout("base");
?>
homepage
```

- Tirian reads + parses the block **before** including the file. Then includes the real file (opcache stays), captures output with `ob_start()`, and strips exactly the header bytes (plus the newline after `$>`) from the front of the buffer.
- Each line: `key` or `key arg1, arg2`. Args parse to an array (numbers as ints).
- Only things that matter before rendering go here. Layout, title, queries stay in PHP.
- Unknown keys = loud error.
- `app/api/` files also get `ob_start` so headers strip and errors are catchable.

### RouteExtensions

```php
class NoSession extends RouteExtension
{
    public static $key = "noSession";
    public static $before = [];       // keys this runs before ("*" = before everything that isn't "*")
    public static $after = [];        // keys this runs after

    function Parse($args) { }         // optional, validate at parse time
    function Before($args) { }        // run before the page executes; may block
}
```

- Registry: `RouteExtensions` (framework files, plugin `Add()`, TirianExt, `src/RouteExtensions/`).
- Ordering: topological sort over extensions present on that route using both sides' `$before`/`$after`. References to keys not on the route are ignored. No relation → written order. Cycle → loud error.
- Built-ins: `method GET, POST` (before *), `rateLimit count, seconds[, bucket]` (before *, bucket defaults to route path), `requireLogin` (Session plugin), `noSession` (Session plugin), `cache seconds` (after *, sends cache headers; meant with noSession).
- Blocking: throw an internal `ViewStop` (with status + optional redirect/body). `View::Render` catches it, discards the buffer, sends the response. Never `exit`.
- DataControllers accept the same keys through the attribute: `#[API(method: 'POST', path: 'upload', route: ['adminOnly', 'sameOrigin', 'rateLimit' => [30, 60]])]`. Same `$args` array shape as route block lines. Checked before the method runs.
- Contradictions (noSession + requireLogin) just fail at runtime.

## Views and layouts

- `View::Layout("base")` → `app/layouts/base.php` through the `Layouts` registry. Nested layouts allowed. Layout reads `View::$currentContent`.
- Return codes: a view can `return 404;` (or 403, 410...). `include` returns that; `View::Render` renders the matching `*404.php` with status. Anything else renders normally.
- `View::Redirect($url, $code = 302)` uses `ViewStop`.
- `View::$name` = current route name (for per-view bundles).
- `View::Asset("home")` outputs the bundle tags (see frontend).
- `View::EmbedTags()` outputs og/twitter meta from `Embed` (port `Site\Embed` style: `Embed::SetTitle`, `SetDescription`, `SetImage`, `SetBannerImage`...).
- `e($value)` global escape helper for echoing in templates.

## Content views

```php
$app->ContentView("app/docs", "*document", "/docs");
```

- Every file below the folder (any extension, dot files skipped) becomes a GET route under the prefix: `app/docs/routing/route-blocks.md` is `/docs/routing/route-blocks`, `index.*` is its folder's route.
- The wrapper view (unrouted, `app/views/*document.php`) renders each file. Its route block applies to every page of the folder. `View::$name` is the wrapper's name without `*`, so `src/js/views/document.js` is the bundle for all of them.
- The wrapper reads `Content::$text` (the file without front matter), `Content::$meta` (yaml front matter from a `---` block at the top), `Content::$file` and `Content::$path`.
- `Content::Pages($prefix)` lists pages for navigation: path, file, title (`title`, or the file name), order (`order`, then path) and meta.
- `Markdown::Parse($text)`: league/commonmark, github flavoured, heading ids. Optional, the wrapper can parse however it wants.
- A content file and a view on the same route, or two content files on one route, is a loud error.

## DataControllers / API

- `#[API(method, path, route: [...])]` on methods of classes in `src/DataControllers/`. Path = `/api/` + controller name split on capitals, lowercased (`PortfolioItem` → `/api/portfolio/item/...`).
- Responses: port inex's `API\Response` (envelope `success` / `message` / `content`, error codes `-1` backend error with errno/errstr/errfile/errline, `-2` user-facing message, packed tables with `_t` keys/data/types). Returning a `Response` from a method outputs JSON. Returning a string echoes it. Arrays → `Response` success.
- Messages `no_permission`, `rate_limited` used by route extensions for JSON routes.

## Config

- `.env` loaded once (vlucas/phpdotenv or a tiny parser; prefer the library).
- `Tirian\Config\ConfigProvider` base: `Key($name, $type, required:, default:, aliases: [], source: 'env'|'json')`, `Get($name)`. Types: `string`, `int`, `bool` (true/false/1/0), `list` (comma split), `json` (raw value from tirian.json). Cast by the definition, never by how the value looks.
- `FrameworkConfigProvider` (`FrameworkConfig::Get`) — core keys (`URL`, `DEV`, cache...) plus keys plugins add when enabled. Framework-level aliases for old names (`DATABASE_HOSTNAME` → `DB_HOST` etc). Using an alias logs a warning: `DATABASE_HOSTNAME is deprecated, rename it to DB_HOST`. In DEV also show it on the page.
- `AppConfigProvider` — autodiscovered at exactly `src/AppConfig.php` class `App\AppConfig`, loaded inside `new App()`. Missing file = no app config. Wrong parent = loud error. App can't redefine framework keys (boot error). App can't add aliases to framework keys.
- Plugin keys: env keys prefixed per plugin (`DEPLOY_*`, `OAUTH_*`, `S3_*`); JSON under `plugins.<name>`. Provider rejects a plugin key outside its prefix.
- All required keys validated at boot, always.
- `harmony env:check`: every defined key, where its value came from (canonical/alias/default/json), missing required keys, `.env` keys nobody defined, plugins configured but not enabled.
- `harmony env:migrate`: rewrites `.env` renaming aliased keys to canonical.

## tirian.json

Committed, same on every machine. Required, may be `{"name": "x"}`; harmony finds the project root by looking for it.

```json
{
  "name": "tanza-web",
  "frontend": { "react": false },
  "after_deploy": ["systemctl restart anthera"],
  "plugins": {
    "deploy": { "repositoryOwner": "anthera-art", "repository": "web" }
  }
}
```

## Maintenance (`Tirian\Maintenance`)

- Flag file `storage/maintenance`. `harmony down` / `harmony up`.
- Checked in `App::Run()` after boot code ran, before routing. One `file_exists`.
- `Maintenance::Bypass()` called by the app (or plugins, e.g. the deploy webhook route) to let a request through.
- Page: `app/views/*maintenance.php`, standalone (no layout/DB/session). Framework default if missing (plain, like ref/anthera-web/views/downtime.php).
- 503, `Retry-After`, `Cache-Control: no-store`. `/api/` routes get JSON 503.

## Timings (`Tirian\Debug\Timings`)

- Port ref/anthera-web/php/Debug/Timings.php.
- Off by default. Core calls `Timings::Enable()` at boot when `DEV` is true; app may also call it. When off, `new Timings()` does nothing (no backtrace).
- Core creates timings for: routing, each route extension, plugin per-request work, view render, layout, every DB query.
- When enabled, data is emitted into the page for a debug panel (`tirian/ui` debug panel on the frontend).

## Database (`Tirian\Database\Connection`)

- Keep the shared public API exactly (all sites call these, ~900 call sites): `execSelect($query, $types, $vars, $cacheKey = "", $cacheLength = 0)`, `execOperation($query, $types, $vars)`, `execSimpleSelect($query, $cacheKey = "", $cacheLength = 0)`, `execSimpleOperation($query)`, `insert($table, $data)`, `getLastInsertId()`, `execSelectStream($query, $types, $vars, callable $callback)` (from inex), `getConnection()` (raw mysqli escape hatch).
- Internals from ref/anthera-web/php/UNTONE/Database/Database.php: utf8mb4, persistent `p:` connection, retry once on "gone away", timings per query. Drop `advExec*`/PDO and the `rand()` key.
- Cache params use Memcache when the Memcache plugin is enabled; otherwise no-op.
- Config keys `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME` (aliases `DATABASE_HOSTNAME`, `DATABASE_USERNAME`, `DATABASE_PASSWORD`, `DATABASE_NAME`).

### Naming

- Tables and columns are PascalCase, `ID` always uppercase: `Users`, `Notes`, `ID`, `UserID`, `LastRan`, `Date`.
- Grouped tables use an underscore between PascalCase groups: `Chat_Messages`, `UserFeedback_Bug`.
- Tables owned by the framework or a plugin live in the `System_` group: `System_Phinx`, `System_Sessions`, `System_Tasks`.
- Index names are PascalCase too (`UserID`, `TypeTarget`).
- Sites with old names (anthera's `Sessions`, inex's `User_ID`) get rename migrations when they're ported. The framework doesn't bend to them.

## Migrations (Phinx)

Phinx is the engine. Tirian builds its config in-process, so there's no `phinx.php` in the site.

- Tracking table `System_Phinx`, `version_order` = `creation`.
- Paths: `database/migrations/` and `database/seeds/` in the site, plus folders plugins register (`Migrations` registry).
- Files are plain Phinx: `YYYYMMDDHHMMSS_snake_name.php`, `final class CamelName extends Migration` using the table builder.
- `Tirian\Database\Migration` extends Phinx's `AbstractMigration` and only adds `$this->Task("Name")`, which runs a task inline. A failing task fails the migration. Plain `AbstractMigration` files work too.

```php
<?php

declare(strict_types=1);

use Tirian\Database\Migration;

final class PortfolioKeys extends Migration
{
    public function up(): void
    {
        $this->table('Portfolio')
            ->addColumn('Key', 'string', ['null' => true, 'limit' => 255])
            ->update();

        $this->Task("PortfolioKeys");
    }

    public function down(): void
    {
        $this->table('Portfolio')->removeColumn('Key')->update();
    }
}
```

- Schema snapshot at `database/schema.php`. The odan generator ships with the framework, so the workflow is: change the DB, run `harmony db:generate <Name>`, review the file.
- Commands (thin wrappers over Phinx): `db:migrate`, `db:rollback`, `db:status`, `db:create <Name>`, `db:generate <Name>`, `db:seed`. `db:migrate` syncs DB views afterwards. New migrations always go in the site's `database/migrations/`.
- `db:generate` leaves out tables owned by framework and plugin migrations (`Migrations::OwnTables([...])` in a plugin's `Register()`).
- In DEV, `db:migrate` rewrites `schema.php` after migrating, but only if the database matched it before. If it didn't, there are hand changes without a migration, so it leaves the file alone and says to run `db:generate`. Outside DEV it never touches `schema.php`, so a deploy can't leave the server's git tree dirty.

## DB views

- Registry `DbViews` (`src/Views/`, `TirianExt`, plugins; `Views` is the page registry). Each class extends `Tirian\Database\View`:

```php
<?php

namespace App\Views;

use Tirian\Database\View;

class Characters extends View
{
    public $requires = [];

    function Select()
    {
        return "SELECT c.*, Users.HumanTag AS OwnerTag FROM Characters c LEFT JOIN Users ON Users.ID = c.Owner";
    }
}
```

- The view is created as `DYN_<ClassName>`. `$requires` lists other view names; they're sorted topologically, a cycle or a missing dependency is a loud error.
- Soft delete: tables listed in tirian.json `database.softDelete` get an `ACT_<Table>` view (`WHERE Deleted IS NULL`).
- Sync runs `CREATE OR REPLACE VIEW` for every view (`ACT_` first, since `DYN_` views may select from them), then drops `DYN_`/`ACT_` views that no longer exist.
- `harmony db:views` runs it by hand. It also runs after `db:migrate` and on deploy.

## Tasks

- Registry `Tasks` (framework, plugins, `src/Tasks/`), **recursive**. Names use dots for subfolders: `src/Tasks/Single/PortfolioKeys.php` is `App\Tasks\Single\PortfolioKeys`, run as `harmony task Single.PortfolioKeys`. Folders are only organisation, nothing is special about any of them.
- `Tirian\Task`: `Run()`, `Log($text)` with the coloured tag, `$frequency` = seconds (int) or null.
- A task without `$frequency` only runs when called (`harmony task <Name>`, or `$this->Task()` in a migration). There is no "run once" tracking.
- The runner logs start/finish, catches exceptions, logs them with file/line/trace, marks the task failed and exits non-zero.
- Runs are recorded in `System_Tasks (TaskName, Frequency, LastRan, Status)`, created by a framework migration, never at runtime.
- `harmony task` with no name lists every task.
- `harmony cron` is one tick: runs every task whose `Frequency` has passed since its `LastRan`, then exits. A lock per task stops overlapping ticks from running the same task twice. It's run every minute by a systemd timer, `harmony cron:units` prints the service and timer for the current site. The shortest frequency is 60 seconds.

## Plugins

### Session
- Only handles sessions. User data belongs to the app: the app reads `Session::UserID()` and loads its own user (e.g. `App\User::Current()`). Bans, invites and so on are app logic in `on_login`.
- Table `System_Sessions (Key, UserID, Csrf, Date, Expires, IP, UserAgent)`, from the plugin's migration. `Key` is the sha256 of the cookie value, so a leaked table can't be used to log in. Indexes `UserID`, `Expires`.
- Cookie `session` (`SESSION_COOKIE` to rename), lifetime `SESSION_LIFETIME`. An `Authorization: Bearer <key>` header is accepted in place of the cookie, for apps.
- Lazy: nothing touches the DB or sends `Set-Cookie` until something calls the API.
- API: `Session::LoggedIn()`, `Session::UserID()` (null when logged out), `Session::Login($id)` (rotates the key), `Session::Logout()`, `Session::CsrfToken()`.
- Return path: `Session::RememberPath()` stores the current path in the `last_path` cookie (only safe local paths, never `/login`, `/oauth`, `/logout`), `Session::ReturnPath($default)` reads it. `requireLogin` and OauthLogin use these.
- CSRF: token in `Csrf`; frontend requests send it in a header automatically (requests hook); `csrf` and `sameOrigin` route extensions check it.
- Route extensions: `requireLogin` (remembers the path, redirects to `/login`, or JSON `no_permission` on api), `noSession`.

### OauthLogin
- Option `provider`: `untone` or `osu`. Built-in provider definitions: authorize url, token url, me url, scopes, field mapping (provider id, username, avatar). See ref anthera/inex `Oauth/Login.php`.
- Option `on_login`: callable `[Class, 'method']`, validated at enable time. Receives `['provider' => ..., 'id' => ..., 'username' => ..., 'avatar' => ..., 'raw' => [...], 'token' => [...]]`. Returns the app's user id (Tirian calls `Session::Login`, then redirects to `Session::ReturnPath("/")`) or `null` (generic error) or a `Response`/redirect.
- Routes `/login`, `/oauth` (callback), `/logout`. Keys `OAUTH_CLIENT_ID`, `OAUTH_CLIENT_SECRET` (aliases `CLIENT_ID`, `CLIENT_SECRET`). Redirect URI built from `URL`.

### Deploy
- JSON: `repositoryOwner`, `repository`. Env: `DEPLOY_GITHUB_TOKEN`, `DEPLOY_WEBHOOK_SECRET`.
- Webhook route verifies GitHub's `X-Hub-Signature-256`, calls `Maintenance::Bypass()` for itself, starts `harmony deploy <tag> --artifact` detached in the background, returns 202. Logs to `storage/deploy.log` (`harmony deploy:log`). Lock file: one deploy at a time; pushes during a deploy queue only the newest tag.
- Always uses the `deploy.yml` workflow. Finds the successful run for the tag's commit SHA, downloads that run's `app-bundle` artifact (see ref/anthera-web/deploy.php).
- `harmony deploy [<tag>] [--artifact <path>]`: `git fetch --tags`, `git checkout <tag>` (or pull if no tag), submodules, `composer install --no-dev --optimize-autoloader`, frontend (unpack artifact, or build on server), if pending migrations: maintenance on → `db:migrate` → off, then `after_deploy` commands from tirian.json. Any failure stops and leaves maintenance on.
- `harmony build --artifact`: builds the frontend and writes `app.tar.gz` (CI side).

### Memcache
- Optional. Backs `rateLimit` and the `execSelect` cache. `rateLimit` falls back to APCu, then files in `storage/`, when Memcache isn't enabled.

## Frontend

- Framework ships an npm package at `tirian-framework/frontend/` named `tirian`. Sites depend on it with `"tirian": "file:../vendor/tirian/framework/frontend"`.
- `"type": "module"`, `exports` subpaths: `tirian` (D2, requests, small utils), `tirian/utils`, `tirian/ui` (toasts, overlay, loader overlays, debug panel), `tirian/elements/*`, `tirian/react`, `tirian/requests`, `tirian/vite`, `tirian/css/*`. `"sideEffects": ["*.css", "./src/elements/*"]`.
- `D2`: base from ref anthera/inex `d2.js` (generic parts only; site-specific statics like `MedalIcon` stay out). Sites extend with `class D2 extends TirianD2`.
- `tirian/requests`: port ref/inex requests.js, minus inex-specific bits (lingui, translate mode, `showBackendError` stays as a default handler). Hooks: `Requests.Hook("request", fn)`, `Requests.Hook("response", async (resp, ctx) => ... ctx.Retry(extra))`, `Requests.OnMessage("rate_limited", fn)`, `Requests.Hook("cacheKey", fn)`. Global hooks plus per-request options that run first. Default English toasts replaceable. Drop the dead `appendCompress` code.
- `tirian/react`: `MountIslands(import.meta.glob(...))` defines `<react-island>`. Islands are created with `D2.ReactIsland(name, props, className)` in js or `View::ReactIsland($name, $props, $className)` in php; neither imports React. Nothing outside `tirian/react` imports React.
- CSS: all in `@layer tirian`. Hardcoded generic monochrome dark defaults stored in ~10 variables (`--t-bg`, `--t-fg`, `--t-accent`, `--t-radius`...). Very basic components only.
- `tirian/vite`: `export default tirian({ overrides }, config => config)` using Vite `mergeConfig`. Defaults: entries = `src/index.js` + every file in `src/js/views/`; `outDir` `../public/dist`; `base` `/dist/`; `manifest: true`; hashed names; css per entry. Reads `tirian.json` (`frontend.react` → dynamically imports `@vitejs/plugin-react`). If a site has no `vite.config.js`, harmony runs Vite with Tirian's config directly. There is no Vite dev server: dev is the same build as prod in watch mode.
- `View::Asset("home")`: always reads `public/dist/.vite/manifest.json` → css links, modulepreloads, entry module scripts. In dev (`storage/dev.json` exists) it also adds a small EventSource script that reloads the page.

## Harmony

- `harmony dev [port]`: PHP dev server on a fixed port (argument, then `tirian.json` `dev.port`, then 8900) plus `vite build --watch`, exactly like the existing sites' webpack watch. Only the reload socket gets a random port (in `storage/dev.json`); it sends a reload after every rebuild and on `.php` changes in `app/` and `src/`. Prints only the URL; Ctrl+C stops both and deletes dev.json.
- `harmony new <name>` / `harmony init`: scaffold the layout above, `tirian.json`, `.env.example`, `.gitignore`, `.github/workflows/deploy.yml` (on tags, runs `harmony build --artifact`, uploads `app-bundle`), `frontend/package.json` with the tirian link, `src/index.js`, `vars.css` stub, no vite.config.js. `--react` adds react deps. Then `composer install`, then `npm install`.
- `harmony down|up`, `task`, `db:*`, `env:check`, `env:migrate`, `deploy`, `deploy:log`, `build`, `routes` (lists routes + their route block keys).
- Ships an nginx snippet (try_files → public/index.php) and a dev router script for `php -S`.
