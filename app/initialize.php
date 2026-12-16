<?php
error_reporting(E_ALL);

$WEB_APP_ROOT_DIR = __DIR__ . '/../';

include(__DIR__ . '/version.php');
$loader = require $WEB_APP_ROOT_DIR . 'src/vendor/autoload.php';
$loader->addPsr4('App\\', __DIR__);

// The tests (tests/run.php) start the site on their own database and mail folder: they set SITE_ENV_FILE
// to a generated settings file. A web server never sets it, so the site reads its own .env.
$envFile = getenv('SITE_ENV_FILE') ?: $WEB_APP_ROOT_DIR . '.env';
if (!is_file($envFile)) {
    http_response_code(500);
    exit("No settings file (.env). Copy .env.example to .env and fill it in, or run: php cli.php setup\n");
}
if (parse_ini_file($envFile) === false) {
    http_response_code(500);
    exit("The .env file has a line PHP cannot read (parse_ini_file). Values with spaces or symbols need \"double quotes\".\n");
}
$config = new \App\Config(false, $envFile);
date_default_timezone_set($config->timezone ?: 'UTC');
ini_set('display_errors', $config->debug ? '1' : '0');
if ((string) $config->database_Port !== '') {
    ini_set('mysqli.default_port', (string) $config->database_Port);
}

// Visitors read the site without a cookie (LazySession); a session starts when someone puts
// something in the cart, opens a form or signs in. HttpOnly, SameSite=Lax; every form that
// changes something carries a CSRF token (Controllers\Base).
if (PHP_SAPI !== 'cli') {
    session_name('site_sess');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 30));
}

$context = new \App\Context($WEB_APP_ROOT_DIR, $config, new \App\LazySession());
$action = new \App\Action($context);

return $action;
