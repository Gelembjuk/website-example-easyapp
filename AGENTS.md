# Guidelines for AI agents working on this site

This is a small-business website (shop, blog, pages, contact form, accounts, admin panel) in
plain PHP on the **EasyApp** micro-framework (`gelembjuk/php-easy-app`), Smarty templates and MySQL.
It is meant to be turned into someone's real site and to run on cheap shared hosting.
Read `docs/ARCHITECTURE.md` once before changing code; `docs/DEPLOY.md` before deploying.

## Skills

- `.claude/skills/new-site-from-template/`: the user describes their site → make this template theirs.
- `.claude/skills/add-content-type/`: a new kind of content (events, recipes, team, FAQ ...).
- `.claude/skills/deploy-to-shared-hosting/`: putting it online, updating it, fixing the live site.

## Running it

```bash
composer install --working-dir=src   # (or php src/composer.phar install -d src)
php cli.php setup                    # .env, database, tables, demo content
php cli.php serve                    # http://127.0.0.1:8080/  admin@example.com / password
php cli.php test                     # the tests: run after every change that touches PHP or templates
php cli.php status                   # what is configured, versions, counts
```

`php cli.php` lists all commands. Letters sent on a local copy are at `/devmail/`.
On Windows use XAMPP (PHP + MariaDB) and Git Bash; the commands are the same.

## The rules of this code base

Keep the patterns; the owner works on many sites built the same way.

**Layers.** `Action.php` (route) → `Controllers` (request in, response out, no SQL) →
`Handlers` (rules, shared by web, admin and CLI) → `Database` (SQL only, one class per table or
small group). Instances: `X::getInstance($this->context)`.

**Routes.** A public controller is added to `Action::PUBLIC`, an admin one to `Action::ADMIN`.
Method names are HTTP method + word: `getEdit`, `postDelete`, `doDbmigrate` (CLI). Arguments are
filled by name and type from the request. A single-word address that is not a controller is a
static page: add new controller words to `Database\Pages::RESERVED` too.

**Responses.** `$this->page('Folder/template', $data, $title, $description)`; redirects with
`RedirectResponse` or `$this->back()`; errors by throwing `App\Exceptions\NotFound|BadRequest|Forbidden`.
After a successful POST always redirect (and `$this->flash('…')` the result).

**Security, always:**
- Every form that POSTs carries `<input type="hidden" name="csrf" value="{$csrf}">` (or `{$CSRF}`
  in the layout); `Controllers\Base` refuses POSTs without it.
- SQL: values only through `$this->string()`, `$this->int()`, `$this->yn()`, `$this->ids()`.
- Templates: `{$x}` is escaped automatically. `nofilter` only for HTML the site rendered itself
  (`Handlers\Markdown`) and JSON-LD built with `json_encode`.
- Admin-only things go under `Controllers\Admin` (extends `Admin\Base`: non-admins get 404).
- Uploads only through `Handlers\Upload`. Secrets only in `.env`, never in code or git.
- Redirect targets from the request only through `$this->back()` (it refuses other sites).

**Money** is integer cents. Format with `Present::money()`. Prices never come from the browser.

**Database changes**: a new `dbCheckN()` at the end of `Database\Migrate::doMigrations()`,
idempotent (look before creating/altering), new NOT NULL columns with a DEFAULT, **and**
`APP_VERSIONS` in `app/version.php` raised (format YYYYMMDDNN). Without the bump the check never
runs on any database that migrated before. Never edit a dbCheck that has run somewhere.
Then `php cli.php db-migrate`. Demo content for a new table: `Handlers\Demo`.

**Modules.** `SITE_MODULE_BLOG|SHOP|CONTACT` in `.env`. A controller of a module sets
`protected string $module = 'shop';`. Menus (`_outer/*.htm`, `$MODULES`), the sitemap (`Seo`) and
the admin menu check the same switch. A new optional feature follows the same pattern.

**Settings** are properties of `App\Config` with a default and a comment; `.env` overrides them by
name (`SHOP_CURRENCY` ↔ `$shop_Currency`). Add the new key to `.env.example` and
`deploy/env.production.example` as well. `.env` is read by `parse_ini_file`: comments start
with `;`, values with spaces or symbols are in `"double quotes"`. One bad line = no settings.

**Templates** in `resources/views/<Controller>/<name>.htm`, layout `_outer/default.htm`, admin
`Admin/*.htm` in `_outer/admin.htm`, shared parts `_shared/`. The look is all in
`public/css/site.css` (colours and fonts are the variables at its top; admin part at the end).
No build step: edit and reload. `?{$ASSETV}` on the CSS/JS link changes with the file, so caches refresh.

**Email** through `Handlers\Mailer`: `send()` (throws) or `notify()` (logs a failure), the HTML
from `$mailer->layout(title, paragraphs, button, url, rows)`.

**Tests** are in `tests/run.php`: groups of checks against the running site on its own database.
A new feature gets a group (`t('name', function () { … ok(…); })`). Run `php cli.php test`;
`php cli.php test cart admin` runs only those groups. All must pass before a commit.

**Text** is written for the site's visitors: plain, short, friendly; errors say what to do.

## Checking your work

After a change: `php cli.php test`, then open the pages you touched (`php cli.php serve`), signed
in as admin and as a visitor, on a narrow window too. If you have a browser tool, take a
screenshot; else ask the user to look. `storage/logs/error.txt` must stay empty.

## Do not

- add a framework, an ORM, a CSS framework or a JavaScript build: the site must stay deployable
  by copying files to cheap hosting;
- commit `.env`, `deploy/deploy.env`, `deploy/.env.production`, `src/vendor/`, `public/media/*`;
- run `php cli.php demo --fresh` on anything but a local copy (it empties the database; it refuses
  unless `DEVSITE = true`);
- deploy without the user asking, or change the live `.env` without saying what changes.
