<?php
/**
 * The site's tests: php tests/run.php   (or: php cli.php test)
 *
 * They drive the real site the way a browser does: start it with PHP's built-in server on its own
 * database (<DATABASE_NAME>_test, made and emptied here; your own database is never touched) and
 * its own mail folder, load the demo content, then open pages, send forms and look at the answers,
 * the database and the letters.
 *
 *   php tests/run.php              everything
 *   php tests/run.php cart admin   only the groups whose names start with these words
 *   php tests/run.php --keep       leave the test server running afterwards (port 8099)
 *
 * Needs: the same PHP and MySQL/MariaDB as the site (the settings come from .env), the curl and
 * mysqli extensions. Exit code 0 = all passed.
 *
 * A new feature gets a new group at the end: t('name', function () { ... }) with ok() checks.
 */

error_reporting(E_ALL);
const PORT = 8099;
const BASE = 'http://127.0.0.1:' . PORT;
const WEBHOOK_SECRET = 'whsec_test_0123456789abcdef';
const DEPLOY_TOKEN = 'test-deploy-token-0123456789abcdef0123456789';

$root = dirname(__DIR__) . '/';
$args = array_slice($argv, 1);
$keep = in_array('--keep', $args, true);
$only = array_values(array_filter($args, fn ($a) => $a[0] !== '-'));

if (!extension_loaded('curl') || !extension_loaded('mysqli')) {
    fwrite(STDERR, "The tests need PHP's curl and mysqli extensions.\n");
    exit(2);
}
$baseEnv = $root . '.env';
if (!is_file($baseEnv)) {
    fwrite(STDERR, "No .env: run php cli.php setup first.\n");
    exit(2);
}
$env = parse_ini_file($baseEnv);
$dbName = ($env['DATABASE_NAME'] ?? 'example_site') . '_test';

// ---- the test settings: a copy of .env with its own database, mail folder and known secrets ----
$tmp = $root . 'storage/tmp/tests/';
@mkdir($tmp, 0775, true);
$mailDir = $tmp . 'mail/';

function write_env(array $over): string
{
    global $baseEnv, $tmp, $dbName, $mailDir;
    $vals = array_merge(parse_ini_file($baseEnv), [
        'BASEURL' => BASE . '/', 'DEVSITE' => 'true', 'DEBUG' => 'true', 'DATABASE_NAME' => $dbName,
        'MAIL_MAILER' => 'file', 'MAIL_DIR' => $mailDir, 'SITE_ADMIN_EMAIL' => 'owner@example.com',
        'SITE_MODULE_BLOG' => 'true', 'SITE_MODULE_SHOP' => 'true', 'SITE_MODULE_CONTACT' => 'true',
        'SHOP_BANK_TRANSFER' => 'true', 'STRIPE_SECRET' => '', 'STRIPE_WEBHOOK_SECRET' => WEBHOOK_SECRET, 'DEPLOY_HOOK_TOKEN' => DEPLOY_TOKEN,
    ], $over);
    $lines = [];
    foreach ($vals as $k => $v) {
        $v = (string) $v;
        $lines[] = $k . ' = ' . ($v === '' || $v === '1' || in_array($v, ['true', 'false'], true) || preg_match('/^\d+$/', $v) ? ($v === '1' ? 'true' : $v) : '"' . str_replace('"', '', $v) . '"');
    }
    $file = $tmp . 'test.env';
    file_put_contents($file, implode("\n", $lines) . "\n");
    return $file;
}

// ---- the database ----
$db = @new mysqli((string) ($env['DATABASE_HOST'] ?? '127.0.0.1'), (string) ($env['DATABASE_USER'] ?? 'root'), (string) ($env['DATABASE_PASSWORD'] ?? ''), '',
    (int) (($env['DATABASE_PORT'] ?? '') ?: 3306));
if ($db->connect_errno) {
    fwrite(STDERR, 'MySQL: ' . $db->connect_error . "\n");
    exit(2);
}
$db->query('DROP DATABASE IF EXISTS `' . $db->real_escape_string($dbName) . '`');
$db->query('CREATE DATABASE `' . $db->real_escape_string($dbName) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db->select_db($dbName);
$db->set_charset('utf8mb4');

function q(string $sql): array
{
    global $db;
    $r = $db->query($sql);
    return $r === true ? [] : $r->fetch_all(MYSQLI_ASSOC);
}
function one(string $sql): ?array
{
    return q($sql)[0] ?? null;
}

/** php cli.php <args> on the test settings. Works on Windows too: no shell in between. */
function cli(string ...$args): string
{
    global $root, $tmp;
    $p = proc_open(array_merge([PHP_BINARY, $root . 'cli.php'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root,
        array_merge(getenv(), ['SITE_ENV_FILE' => $tmp . 'test.env']));
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    if (proc_close($p) !== 0) {
        throw new RuntimeException('php cli.php ' . implode(' ', $args) . " failed:\n" . $out);
    }
    return $out;
}

// ---- the server ----
$server = null;
function start_server(array $over = []): void
{
    global $server, $root, $tmp;
    stop_server();
    $envFile = write_env($over);
    $cmd = [PHP_BINARY, '-S', '127.0.0.1:' . PORT, '-t', $root . 'public', $root . 'tools/devserver.php'];
    $server = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $tmp . 'server.log', 'a'], 2 => ['file', $tmp . 'server.log', 'a']], $pipes, $root,
        array_merge(getenv(), ['SITE_ENV_FILE' => $envFile]));
    for ($i = 0; $i < 50; $i++) {
        usleep(100000);
        if (@fsockopen('127.0.0.1', PORT)) {
            return;
        }
    }
    throw new RuntimeException('the test server did not start: see ' . $tmp . 'server.log');
}
function stop_server(): void
{
    global $server;
    if ($server) {
        proc_terminate($server);
        proc_close($server);
        $server = null;
        usleep(200000);
    }
}

// ---- a browser: cookies kept per $who ----
final class Res {
    public function __construct(public int $code, public string $body, public array $headers) {}
    public function location(): string
    {
        return $this->headers['location'] ?? '';
    }
    /** The CSRF token of the first form on the page. */
    public function csrf(): string
    {
        return preg_match('/name="csrf" value="([^"]+)"/', $this->body, $m) ? $m[1] : '';
    }
    public function has(string $s): bool
    {
        return str_contains($this->body, $s);
    }
}
function http(string $who, string $method, string $path, array $data = [], array $headers = [], ?string $raw = null): Res
{
    global $tmp;
    $c = curl_init(BASE . $path);
    $h = [];
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20,
        CURLOPT_COOKIEFILE => $tmp . "cookies-$who.txt", CURLOPT_COOKIEJAR => $tmp . "cookies-$who.txt",
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$h) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $h[strtolower(trim($k))] = trim($v);
            }
            return strlen($line);
        },
    ]);
    if ($method === 'POST') {
        curl_setopt($c, CURLOPT_POSTFIELDS, $raw ?? http_build_query($data));
    }
    $body = (string) curl_exec($c);
    $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    // DEBUG is on for the tests, so PHP shows its warnings in the page: none may appear anywhere.
    if (preg_match('~(<b>)?(Warning|Notice|Deprecated|Fatal error)(</b>)?: .{0,200}~', $body, $m)) {
        ok(false, "PHP $m[2] on $method $path", strip_tags($m[0]));
    }
    // Every picture, script and link points from the site's root (or elsewhere): a relative one
    // breaks as soon as the page is one folder deeper (/admin/products/img/... instead of /img/...).
    if (preg_match_all('~\s(?:src|href)="(?!/|https?:|mailto:|#|data:)([^"]+)"~', $body, $m)) {
        ok(false, "relative address on $method $path", implode(', ', array_unique($m[1])));
    }
    return new Res($code, $body, $h);
}
function get(string $who, string $path): Res
{
    return http($who, 'GET', $path);
}
/** Opens $formPage for the CSRF token, then posts $data to $action. */
function submit(string $who, string $formPage, string $action, array $data): Res
{
    $token = get($who, $formPage)->csrf();
    return http($who, 'POST', $action, $data + ['csrf' => $token]);
}
function fresh(string $who): void
{
    global $tmp;
    @unlink($tmp . "cookies-$who.txt");
}
function login(string $who, string $email, string $password = 'password'): Res
{
    fresh($who);
    return submit($who, '/login/', '/login/', ['email' => $email, 'password' => $password]);
}
function letters(): array
{
    global $mailDir;
    $files = glob($mailDir . '*.html') ?: [];
    sort($files);
    return array_map('file_get_contents', $files);
}
function clear_letters(): void
{
    global $mailDir;
    array_map('unlink', glob($mailDir . '*.html') ?: []);
}
function letter_to(string $email, string $subjectPart = ''): ?string
{
    foreach (array_reverse(letters()) as $l) {
        if (str_starts_with($l, "To: $email\n") && ($subjectPart === '' || str_contains(strtok(substr($l, strpos($l, "\n") + 1), "\n"), $subjectPart))) {
            return $l;
        }
    }
    return null;
}

// ---- checks ----
$groups = [];
$failed = 0;
$passed = 0;
$current = '';
function t(string $name, callable $f): void
{
    global $groups;
    $groups[$name] = $f;
}
function ok(bool $cond, string $what, string $detail = ''): void
{
    global $failed, $passed, $current;
    if ($cond) {
        $passed++;
        return;
    }
    $failed++;
    echo "  ✗ [$current] $what" . ($detail !== '' ? "\n      " . str_replace("\n", "\n      ", substr($detail, 0, 600)) : '') . "\n";
}
function eq($got, $want, string $what): void
{
    ok($got == $want, $what, 'expected ' . var_export($want, true) . ', got ' . var_export($got, true));
}
function product(string $slug): array
{
    return one("SELECT * FROM products WHERE slug='" . addslashes($slug) . "'");
}
function stock(string $slug): int
{
    return (int) product($slug)['stock'];
}
function checkout_fields(array $over = []): array
{
    return $over + ['name' => 'Test Buyer', 'email' => 'buyer@example.com', 'phone' => '', 'address' => 'Teststr. 1', 'city' => 'Berlin',
        'postcode' => '10115', 'country' => 'DE', 'note' => '', 'payment' => 'bank'];
}
function signed(string $payload, ?int $t = null, string $secret = WEBHOOK_SECRET): array
{
    $t = $t ?? time();
    return ['Content-Type: application/json', 'Stripe-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $payload, $secret)];
}

// =========================================================================================
// The groups
// =========================================================================================

t('pages', function () {
    foreach (['/', '/shop/', '/shop/morning-mug/', '/shop/category/mugs/', '/shop/?q=bowl&sort=price', '/blog/', '/blog/category/guides/',
        '/about/', '/contact/', '/cart/', '/login/', '/register/', '/login/forgot/'] as $p) {
        eq(get('anon', $p)->code, 200, "GET $p");
    }
    foreach (['/nope/', '/blog/nope/', '/shop/nope/', '/shop/prototype-mug/', '/admin/nope/'] as $p) {
        eq(get('anon', $p)->code, 404, "GET $p is 404");
    }
    $home = get('anon', '/');
    ok(!isset($home->headers['set-cookie']), 'reading the site starts no session (no cookie)');
    ok($home->has('og:title') && $home->has('rel="canonical"'), 'the home page has OpenGraph and canonical');
    $p = get('anon', '/shop/morning-mug/');
    ok($p->has('"@type":"Product"') && $p->has('"price":"24.00"'), 'a product page has Product JSON-LD', $p->body);
    $post = get('anon', '/blog/putting-the-site-online/');
    ok($post->has('"@type":"BlogPosting"'), 'a post has BlogPosting JSON-LD');
});

t('content-states', function () {
    $draft = one("SELECT slug FROM posts WHERE published_at IS NULL LIMIT 1")['slug'];
    $later = one("SELECT slug FROM posts WHERE published_at > NOW() LIMIT 1")['slug'];
    eq(get('anon', "/blog/$draft/")->code, 404, 'a draft is hidden from visitors');
    eq(get('anon', "/blog/$later/")->code, 404, 'a scheduled post is hidden until its date');
    ok(!get('anon', '/blog/')->has("/blog/$draft/"), 'the blog list leaves the draft out');
    login('admin', 'admin@example.com');
    $r = get('admin', "/blog/$draft/");
    ok($r->code === 200 && $r->has('A draft'), 'an admin sees the draft, marked as one');
    ok($r->has('noindex'), 'the draft preview is noindex');
    q("UPDATE pages SET published='n' WHERE slug='terms'");
    eq(get('anon', '/terms/')->code, 404, 'an unpublished page is 404');
    q("UPDATE pages SET published='y' WHERE slug='terms'");
});

t('seo', function () {
    $s = get('anon', '/sitemap.xml');
    ok($s->code === 200 && str_contains($s->headers['content-type'] ?? '', 'xml'), 'sitemap.xml is XML');
    ok($s->has(BASE . '/shop/morning-mug/') && $s->has(BASE . '/blog/putting-the-site-online/') && $s->has(BASE . '/about/'), 'the sitemap lists products, posts and pages');
    ok(!$s->has('prototype-mug'), 'the sitemap leaves out a hidden product');
    $r = get('anon', '/robots.txt');
    ok($r->has('Sitemap: ' . BASE . '/sitemap.xml') && $r->has('Disallow: /admin/'), 'robots.txt points at the sitemap and keeps out of /admin/', $r->body);
    $f = get('anon', '/blog/feed/');
    ok($f->has('<rss') && $f->has('<item>'), 'the RSS feed has items');
    ok(get('anon', '/cart/')->has('noindex'), 'the cart is noindex');
});

t('cart', function () {
    fresh('shopper');
    $mug = product('morning-mug');
    $r = submit('shopper', '/shop/morning-mug/', '/cart/add/', ['product' => $mug['id'], 'qty' => 2]);
    eq($r->code, 302, 'adding to the cart redirects');
    $cart = get('shopper', '/cart/');
    ok($cart->has('Morning Mug') && $cart->has('€48.00'), 'the cart shows the line and its total', $cart->body);
    $r = http('shopper', 'POST', '/cart/add/', ['product' => $mug['id'], 'qty' => 1]);
    eq($r->code, 400, 'a POST without the CSRF token is refused');
    submit('shopper', '/cart/', '/cart/add/', ['product' => $mug['id'], 'qty' => 9999]);
    $line = preg_match('/name="qty\[' . $mug['id'] . '\]" value="(\d+)"/', get('shopper', '/cart/')->body, $m) ? (int) $m[1] : 0;
    eq($line, (int) $mug['stock'], 'the cart never holds more than the stock');
    $hidden = product('prototype-mug');
    submit('shopper', '/cart/', '/cart/add/', ['product' => $hidden['id'], 'qty' => 1]);
    ok(!get('shopper', '/cart/')->has('Prototype'), 'a hidden product cannot be added');
    submit('shopper', '/cart/', '/cart/update/', ['qty' => [$mug['id'] => 0]]);
    ok(get('shopper', '/cart/')->has('Your cart is empty'), 'quantity 0 removes the line');
});

t('checkout', function () {
    clear_letters();
    fresh('buyer');
    $bowl = product('serving-bowl');
    $before = (int) $bowl['stock'];
    submit('buyer', '/shop/serving-bowl/', '/cart/add/', ['product' => $bowl['id'], 'qty' => 1]);
    $r = submit('buyer', '/checkout/', '/checkout/', checkout_fields(['email' => 'not-an-email', 'country' => 'US']));
    ok($r->code === 200 && $r->has('check the email') && $r->has('do not deliver'), 'checkout shows the errors next to the fields');
    $r = submit('buyer', '/checkout/', '/checkout/', checkout_fields(['price' => 1, 'total' => 1]));
    eq($r->code, 302, 'a correct checkout redirects to the order');
    ok(preg_match('~/order/([a-f0-9]{40,})/~', $r->location(), $m) === 1, 'to its secret link', $r->location());
    $token = $m[1] ?? '';
    $o = one("SELECT * FROM orders ORDER BY id DESC LIMIT 1");
    eq((int) $o['subtotal'], (int) $bowl['price'], 'the price comes from the database, not from the form');
    eq((int) $o['total'], (int) $bowl['price'] + ((int) $bowl['price'] >= 5000 ? 0 : 490), 'shipping is added below the free-shipping line');
    eq($o['status'], 'pending', 'a bank-transfer order waits for payment');
    eq(stock('serving-bowl'), $before - 1, 'the stock goes down when the order is placed');
    ok(one("SELECT token_hash FROM orders WHERE id=" . (int) $o['id'])['token_hash'] === hash('sha256', $token), 'only the hash of the link is stored');
    $page = get('anon', "/order/$token/");
    ok($page->code === 200 && $page->has($o['number']) && $page->has('IBAN'), 'the order link works without signing in and shows the bank details');
    eq(get('anon', '/order/' . str_repeat('a', 64) . '/')->code, 404, 'a wrong order link is 404');
    ok(get('buyer', '/cart/')->has('Your cart is empty'), 'the cart is empty after the order');
    ok(letter_to('buyer@example.com', 'received') !== null, 'the customer gets the order email');
    ok(letter_to('owner@example.com', 'New order') !== null, 'the owner gets the order email');
    $GLOBALS['last_order'] = (int) $o['id'];
});

t('stock', function () {
    $vase = product('bud-vase');
    q("UPDATE products SET stock=1 WHERE id=" . (int) $vase['id']);
    fresh('a');
    fresh('b');
    submit('a', '/shop/bud-vase/', '/cart/add/', ['product' => $vase['id'], 'qty' => 1]);
    submit('b', '/shop/bud-vase/', '/cart/add/', ['product' => $vase['id'], 'qty' => 1]);
    eq(submit('a', '/checkout/', '/checkout/', checkout_fields())->code, 302, 'the first buyer gets the last piece');
    $r = submit('b', '/checkout/', '/checkout/', checkout_fields());
    ok($r->code === 200 && $r->has('sold out'), 'the second buyer is told it has just sold out', $r->body);
    eq(stock('bud-vase'), 0, 'the stock never goes below 0');
    ok(get('anon', '/shop/bud-vase/')->has('Sold out'), 'the product page says Sold out');
});

t('admin', function () {
    fresh('anon');
    $r = get('anon', '/admin/');
    ok($r->code === 302 && str_contains($r->location(), '/login/'), 'a visitor is sent to sign in');
    login('cust', 'customer@example.com');
    eq(get('cust', '/admin/')->code, 404, 'a customer gets 404 at /admin/');
    eq(get('cust', '/admin/orders/')->code, 404, 'and in every section');
    $r = login('admin', 'admin@example.com');
    ok(str_contains($r->location(), '/admin/'), 'an admin lands in the admin panel');
    foreach (['/admin/', '/admin/orders/', '/admin/products/', '/admin/products/edit/0/', '/admin/posts/', '/admin/posts/edit/0/', '/admin/pages/',
        '/admin/categories/?kind=shop', '/admin/categories/?kind=blog', '/admin/messages/', '/admin/users/'] as $p) {
        eq(get('admin', $p)->code, 200, "admin GET $p");
    }
    // a product, end to end
    $r = submit('admin', '/admin/products/edit/0/', '/admin/products/edit/0/', ['name' => 'Test Jug', 'price_input' => '31,50', 'stock' => 4, 'active' => '1',
        'description_md' => "Hello **jug**\n\n<script>alert(1)</script>"]);
    eq($r->code, 302, 'a new product is saved');
    $p = product('test-jug');
    eq((int) $p['price'], 3150, '31,50 is kept as 3150 cents');
    $page = get('anon', '/shop/test-jug/');
    ok($page->has('<strong>jug</strong>') && !$page->has('<script>alert(1)'), 'Markdown is rendered and raw HTML is not let through', $page->body);
    $r = submit('admin', '/admin/products/edit/0/', '/admin/products/edit/0/', ['name' => '', 'price_input' => 'abc']);
    ok($r->code === 200 && $r->has('A name is needed') && $r->has('A price like'), 'a bad product form shows its errors');
    // an order's status (the order the checkout group placed: placed here first when that group did not run)
    if (!isset($GLOBALS['last_order'])) {
        $GLOBALS['groups']['checkout']();
        login('admin', 'admin@example.com');
    }
    $id = $GLOBALS['last_order'];
    $o = one("SELECT * FROM orders WHERE id=" . (int) $id);
    clear_letters();
    submit('admin', "/admin/orders/view/$id/", "/admin/orders/status/$id/", ['to' => 'paid']);
    eq(one("SELECT status FROM orders WHERE id=" . (int) $id)['status'], 'paid', 'the admin marks a bank order paid');
    ok(letter_to($o['email'], 'Payment received') !== null, 'the customer is told');
    submit('admin', "/admin/orders/view/$id/", "/admin/orders/status/$id/", ['to' => 'pending']);
    eq(one("SELECT status FROM orders WHERE id=" . (int) $id)['status'], 'paid', 'a status cannot go backwards');
    $stock = stock('serving-bowl');
    submit('admin', "/admin/orders/view/$id/", "/admin/orders/status/$id/", ['to' => 'cancelled']);
    eq(stock('serving-bowl'), $stock + 1, 'cancelling puts the stock back');
    // pages: a reserved address
    $r = submit('admin', '/admin/pages/edit/0/', '/admin/pages/edit/0/', ['title' => 'Shop', 'slug' => 'shop', 'body_md' => 'x', 'published' => '1']);
    ok($r->has('taken by the site itself'), 'a page cannot take /shop/');
    $r = submit('admin', '/admin/pages/edit/0/', '/admin/pages/edit/0/', ['title' => 'Opening hours', 'body_md' => 'Mon–Fri', 'published' => '1', 'in_footer' => '1']);
    eq($r->code, 302, 'a new page is saved');
    ok(get('anon', '/opening-hours/')->has('Mon–Fri') && get('anon', '/')->has('href="/opening-hours/"'), 'the page is online and in the footer');
    // users: cannot lock yourself out
    $me = one("SELECT id FROM users WHERE email='admin@example.com'")['id'];
    eq(submit('admin', '/admin/users/', "/admin/users/admin/$me/", ['on' => 0])->code, 400, 'an admin cannot remove their own rights');
});

t('accounts', function () {
    clear_letters();
    fresh('new');
    $r = submit('new', '/register/', '/register/', ['name' => 'Newbie', 'email' => 'new@example.com', 'password' => 'long-enough-1']);
    eq($r->code, 302, 'registration signs in and redirects');
    $l = letter_to('new@example.com', 'Confirm');
    ok($l !== null && preg_match('~/register/confirm/\?t=([a-f0-9]+)~', $l, $m) === 1, 'a confirmation letter with a link arrives');
    eq(get('new', '/register/confirm/?t=' . ($m[1] ?? 'x'))->code, 200, 'the confirm link works');
    ok(one("SELECT email_confirmed_at FROM users WHERE email='new@example.com'")['email_confirmed_at'] !== null, 'the email is confirmed');
    $r = submit('x', '/register/', '/register/', ['name' => 'Again', 'email' => 'new@example.com', 'password' => 'long-enough-1']);
    ok($r->has('already'), 'the same email cannot register twice');
    // lockout
    fresh('bad');
    for ($i = 0; $i < 5; $i++) {
        submit('bad', '/login/', '/login/', ['email' => 'customer@example.com', 'password' => 'wrong' . $i]);
    }
    $r = login('bad', 'customer@example.com');
    ok($r->has('Too many attempts'), 'five wrong passwords lock the account, even for the right one', $r->body);
    q("UPDATE users SET login_failures=0, login_locked_until=NULL WHERE email='customer@example.com'");
    // reset
    clear_letters();
    $r = submit('r', '/login/forgot/', '/login/forgot/', ['email' => 'nobody@example.com']);
    ok($r->has('If this address has an account'), 'the reset form does not tell who has an account');
    ok(letters() === [], 'and sends nothing to an unknown address');
    submit('r', '/login/forgot/', '/login/forgot/', ['email' => 'customer@example.com']);
    $l = letter_to('customer@example.com', 'password');
    ok($l !== null && preg_match('~/login/reset/\?t=([a-f0-9]+)~', $l, $m) === 1, 'the reset letter has a link');
    $t = $m[1] ?? 'x';
    $r = submit('r', "/login/reset/?t=$t", '/login/reset/', ['t' => $t, 'password' => 'brand-new-pass']);
    eq($r->code, 302, 'a new password is set');
    ok(str_contains(login('r2', 'customer@example.com', 'brand-new-pass')->location(), '/'), 'the new password works');
    eq(get('r3', "/login/reset/?t=$t")->has('does not work any more'), true, 'the link works once only');
    // own orders only
    login('cust', 'customer@example.com', 'brand-new-pass');
    $mine = one("SELECT id FROM orders WHERE user_id=(SELECT id FROM users WHERE email='customer@example.com') LIMIT 1")['id'];
    $other = one("SELECT id FROM orders WHERE user_id IS NULL OR user_id<>(SELECT id FROM users WHERE email='customer@example.com') LIMIT 1")['id'];
    eq(get('cust', "/me/order/$mine/")->code, 200, 'a customer opens their own order');
    eq(get('cust', "/me/order/$other/")->code, 404, "and not someone else's");
    q("UPDATE users SET password_hash='" . addslashes(password_hash('password', PASSWORD_DEFAULT)) . "' WHERE email='customer@example.com'");
});

t('contact', function () {
    clear_letters();
    fresh('c');
    $page = get('c', '/contact/');
    $r = http('c', 'POST', '/contact/', ['csrf' => $page->csrf(), 'name' => 'Bot', 'email' => 'bot@example.com', 'body' => 'Buy cheap things now please']);
    ok($r->code === 302 || $r->has('Thank you'), 'a form sent at once looks accepted');
    eq((int) one("SELECT COUNT(*) n FROM messages WHERE email='bot@example.com'")['n'], 0, 'but is dropped as spam (too fast)');
    sleep(3);
    $r = http('c', 'POST', '/contact/', ['csrf' => $page->csrf(), 'name' => 'Bot', 'email' => 'bot@example.com', 'body' => 'Buy cheap things now please', 'website' => 'http://spam']);
    eq((int) one("SELECT COUNT(*) n FROM messages WHERE email='bot@example.com'")['n'], 0, 'a filled hidden field is dropped too');
    $r = http('c', 'POST', '/contact/', ['csrf' => $page->csrf(), 'name' => 'Ann', 'email' => 'ann@example.com',
        'body' => 'http://a.example http://b.example http://c.example http://d.example']);
    ok($r->has('at most 3 links'), 'more than 3 links are refused');
    $r = http('c', 'POST', '/contact/', ['csrf' => $page->csrf(), 'name' => 'Ann', 'email' => 'ann@example.com', 'subject' => 'Custom mug',
        'body' => 'Could you make a mug with my name on it?']);
    eq($r->code, 302, 'a real message is accepted');
    $r = http('c', 'POST', '/contact/', ['csrf' => $page->csrf(), 'name' => 'Ann', 'email' => 'ann@example.com', 'body' => 'The same form sent once more']);
    eq((int) one("SELECT COUNT(*) n FROM messages WHERE email='ann@example.com'")['n'], 1, 'one shown form sends one message');
    eq((int) one("SELECT COUNT(*) n FROM messages WHERE email='ann@example.com'")['n'], 1, 'and kept for the admin panel');
    $l = letter_to('owner@example.com', 'Custom mug');
    ok($l !== null && str_contains($l, 'Reply-To: ann@example.com'), 'the owner gets it, with Reply-To set to the sender');
});

t('stripe-webhook', function () {
    fresh('sw');
    $mug = product('espresso-cup');
    submit('sw', '/shop/espresso-cup/', '/cart/add/', ['product' => $mug['id'], 'qty' => 1]);
    submit('sw', '/checkout/', '/checkout/', checkout_fields());
    $o = one("SELECT * FROM orders ORDER BY id DESC LIMIT 1");
    q("UPDATE orders SET payment='card', stripe_session='cs_test_123' WHERE id=" . (int) $o['id']);
    $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_123', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']]]);
    eq(http('x', 'POST', '/stripe/webhook/', [], signed($payload, null, 'whsec_wrong'), $payload)->code, 400, 'a wrong signature is refused');
    eq(http('x', 'POST', '/stripe/webhook/', [], signed($payload, time() - 600), $payload)->code, 400, 'an old signature is refused');
    eq(one("SELECT status FROM orders WHERE id=" . (int) $o['id'])['status'], 'pending', 'and nothing changes');
    eq(http('x', 'POST', '/stripe/webhook/', [], signed($payload), $payload)->code, 200, "Stripe's real call is accepted");
    eq(one("SELECT status FROM orders WHERE id=" . (int) $o['id'])['status'], 'paid', 'the order is paid');
    clear_letters();
    http('x', 'POST', '/stripe/webhook/', [], signed($payload), $payload);
    ok(letter_to($o['email'], 'Payment received') === null, 'a repeated call does not email twice');
});

t('deploy-hook', function () {
    eq(http('x', 'POST', '/deploy/hook/', [], ['X-Deploy-Token: wrong'])->code, 404, 'a wrong token is 404');
    $r = http('x', 'POST', '/deploy/hook/', [], ['X-Deploy-Token: ' . DEPLOY_TOKEN]);
    ok($r->code === 200 && $r->has('compiled templates cleared'), 'the right token migrates and clears the template cache', $r->body);
});

t('framework', function () {
    // only a controller's own endpoint methods answer, never the framework's helpers
    foreach (['/cart/ownname/', '/cart/userid/', '/cart/instance/', '/contact/defaultauthexceptionredirecturl/'] as $p) {
        eq(get('anon', $p)->code, 404, "GET $p is 404");
    }
    // DO (the cli.php commands) is refused from the web
    // (405 from the framework; PHP's own test server already refuses an unknown method with 501)
    $do = http('anon', 'DO', '/cli/status/')->code;
    ok(in_array($do, [405, 501], true), 'a web request with method DO is refused', (string) $do);
    // the session cookie is HttpOnly + SameSite, and signing in gives a new session id
    global $tmp;
    $jar = fn () => preg_match('/\tsite_sess\t(\S+)/', (string) @file_get_contents($tmp . 'cookies-fw.txt'), $m) ? $m[1] : '';
    fresh('fw');
    $form = get('fw', '/login/');
    $before = $jar();
    ok($before !== '' && stripos($form->headers['set-cookie'] ?? '', 'httponly') !== false
        && stripos($form->headers['set-cookie'] ?? '', 'samesite=lax') !== false, 'the session cookie is HttpOnly and SameSite=Lax', $form->headers['set-cookie'] ?? '');
    http('fw', 'POST', '/login/', ['email' => 'admin@example.com', 'password' => 'password', 'csrf' => $form->csrf()]);
    $after = $jar();
    ok($after !== '' && $after !== $before, 'signing in gives a new session id');
    eq(get('fw', '/admin/')->code, 200, 'and the new session is signed in');
});

t('modules', function () {
    start_server(['SITE_MODULE_SHOP' => 'false', 'SITE_MODULE_BLOG' => 'false', 'SITE_MODULE_CONTACT' => 'false']);
    foreach (['/shop/', '/shop/morning-mug/', '/cart/', '/checkout/', '/blog/', '/blog/feed/', '/contact/'] as $p) {
        eq(get('anon', $p)->code, 404, "with the module off, $p is 404");
    }
    $home = get('anon', '/');
    ok($home->code === 200 && !$home->has('href="/shop/"') && !$home->has('href="/blog/"') && !$home->has('href="/contact/"'), 'the menus leave them out');
    ok(!get('anon', '/sitemap.xml')->has('/shop/'), 'so does the sitemap');
    login('admin', 'admin@example.com');
    eq(get('admin', '/admin/orders/')->code, 404, 'and the admin panel');
    eq(get('admin', '/admin/pages/')->code, 200, 'pages still work');
    start_server();
});

// =========================================================================================

$started = microtime(true);
try {
    write_env([]);
    cli('db-migrate');
    cli('demo');
    @mkdir($mailDir, 0775, true);
    clear_letters();
    start_server();
    foreach ($groups as $name => $f) {
        if ($only && !array_filter($only, fn ($o) => str_starts_with($name, $o))) {
            continue;
        }
        $current = $name;
        $before = $failed;
        echo str_pad($name, 18);
        $f();
        echo ($failed === $before ? "ok\n" : '');
    }
} catch (Throwable $e) {
    $failed++;
    echo "\n  ✗ [$current] crashed: " . $e->getMessage() . "\n";
} finally {
    if (!$keep) {
        stop_server();
    }
}
printf("\n%d checks passed, %d failed (%.1f s)%s\n", $passed, $failed, microtime(true) - $started,
    $keep ? "\nThe test server is still at " . BASE . '/ (database ' . $dbName . ')' : '');
if ($failed) {
    echo "The site's own log: storage/logs/error.txt, the test server's: storage/tmp/tests/server.log\n";
}
exit($failed ? 1 : 0);
