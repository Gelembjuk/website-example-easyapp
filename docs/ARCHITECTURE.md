# How the site is built

## A request, from the address to the page

```
public/index.php                 the only entry point (public/.htaccess sends every address here)
  app/initialize.php             autoload, .env → App\Config, time zone, session cookie, App\Context
  app/Action.php                 the router: which controller and method answer the address
    app/Controllers/X.php        reads the request, checks, calls handlers, returns a response
      app/Handlers/Y.php         the business rules (cart, orders, email, Stripe, uploads ...)
        app/Database/Z.php       SQL for one table (or a few that belong together)
  resources/views/X/name.htm     the Smarty template, inside resources/views/_outer/default.htm
```

### Routing (`app/Action.php`)

`/{controller}/{method}/{id}/`. The controller comes from the table `PUBLIC` (or `ADMIN` for
`/admin/{section}/`); the method is the HTTP method + the word: `GET /shop/` →
`Shop::get()`, `POST /cart/add/` → `Cart::postAdd()`, `GET /admin/products/edit/5/` →
`Admin\Products::getEdit()` with `id = 5`. Short forms: `/blog/{slug}/`, `/shop/{slug}/`,
`/order/{token}/`, `/sitemap.xml`, `/robots.txt`. Any other single word is a static page
(`Page`), so that rule stays last, and `Database\Pages::RESERVED` keeps pages off the words the
site uses. An unknown method is a quiet 404 (`Base::getMissing`).

### Controllers

Method arguments are filled from the request by name and type:
`postAdd(int $product = 0, int $qty = 1)` gets `$_POST['product']` as an int. A method returns:

- `$this->page('Shop/index', [...data], 'Title', 'description')`: a page (template + layout);
- `new RedirectResponse('/cart/')`, `$this->back($back, '/')` (only to this site);
- `$this->raw($xml, 'application/xml')`: no layout;
- or throws `App\Exceptions\NotFound` (404), `BadRequest` (400), `Forbidden` (403):
  `Base::exceptionToResponse` makes the error page. Anything else is logged in
  `storage/logs/error.txt` and shown as a calm 500 page (details only with `DEBUG = true`).

`Controllers\Base` gives every page its shared data (menus, the signed-in user, the cart
count, CSRF, flash message, canonical, OpenGraph) and:

- checks the **CSRF token** on every POST (`beforePostAction`); Stripe's webhook and the deploy
  hook turn it off and check a signature / token instead;
- answers 404 for a whole controller whose **module** is off (`protected string $module = 'shop'`).

`Signed` = only signed-in users (others go to `/login/?back=…`). `Admin\Base` = only admins
(others get 404), own layout `_outer/admin.htm`, templates under `resources/views/Admin/`.
`Cli` = the commands of `cli.php`, refuses web calls.

### Handlers and Database

Every handler and table class is a singleton per request: `Shop::getInstance($this->context)`.
Handlers hold the rules and are what controllers, the admin panel and `cli.php` share; e.g.
`Handlers\Shop::placeOrder()` checks the form, locks the product rows, takes the stock, writes
the order and sends the emails. Table classes hold only SQL, built with `$this->string()`,
`$this->int()`, `$this->yn()` (never raw values in SQL).

### Templates

Smarty 5 with **auto-escaping on**: `{$x}` is always safe. `{$x nofilter}` only for HTML the
site made itself: Markdown rendered by `Handlers\Markdown` (raw HTML in Markdown is escaped, unsafe
links dropped) and JSON-LD. Shared parts in `resources/views/_shared/`.

## Data

| table | what |
|---|---|
| users | accounts; `is_admin`, `blocked`, confirmation / reset token hashes, login lockout |
| pages | static pages, Markdown + its HTML, `in_menu` / `in_footer` / `published` |
| posts, post_categories | the blog; `published_at` NULL = draft, in the future = scheduled |
| products, product_categories | the catalogue; money in **cents**; `active` = on sale |
| orders, order_items | prices and names copied in at checkout; `token_hash` = sha256 of the secret link |
| messages | the contact form |

**Schema changes** (`app/Database/Migrate.php`): add `dbCheckN()` at the end of the list, make it
idempotent (look before you create: `checkTableExists`, `SHOW COLUMNS`), **and** raise
`APP_VERSIONS` in `app/version.php`. Migrations run only when that number differs from the
database's, so a new check without the bump never runs anywhere that has migrated before. Never
edit a check that has run somewhere. New NOT NULL columns get a DEFAULT. `php cli.php db-migrate`
runs them; every deploy does it too.

## Money, stock, orders

- Money is an integer number of cents everywhere; `Present::money()` formats it.
- The cart (session) holds only product ids and quantities. Prices always come from the database.
- Stock is taken when the order is placed, inside a transaction with the product rows locked
  (`SELECT … FOR UPDATE`): two buyers can never get the last piece. Cancelling gives it back.
- Status changes follow `Handlers\Shop::NEXT`; an UPDATE that finds the order changed meanwhile
  does nothing (`ROW_COUNT()`), so a webhook and an admin cannot both act on one order.
- Stripe: Checkout Session; paid when the webhook (signature checked, 5 minutes) or the return
  page says so, whichever is first. Expired sessions cancel the order.

## Email

`Handlers\Mailer`: `MAIL_MAILER = smtp` (the hosting's mailbox, via PHPMailer), `mail`, or `file`
(local: written to `storage/mail/`, listed at `/devmail/`). Sent while the page answers: no queue,
no cron. `notify()` never breaks a page; a failure is logged.

## Security, in short

Sessions only when needed (reading the site sets no cookie); HttpOnly + SameSite=Lax cookie, a new
session id at sign-in; only real endpoint methods answer (EasyApp 0.4), the `do*` commands only from `cli.php`;
CSRF on every POST; passwords with `password_hash`; tokens stored as sha256; 5 wrong passwords =
15 min lock; the reset form does not reveal who has an account; uploads checked as real pictures,
random names, nothing executable in `public/media/`; `.htaccess` denies the code folders when the
whole project lands in the web root; one time zone for PHP and MySQL (`TIMEZONE`).

## Folders

```
app/            the code (above)               resources/views/  templates
public/         what the domain shows          public/media/     uploaded pictures (server's own)
storage/        logs, tmp, compiled templates  src/              composer.json and vendor/
deploy/         build and deploy scripts       tests/run.php     the tests
cli.php         the command line               tools/            dev server router, setup
```
