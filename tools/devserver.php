<?php
// Router for PHP's built-in web server (php cli.php serve). Files that exist in public/ are served
// as they are; every other address goes to the site, the same way public/.htaccess does it on Apache.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/' && is_file(__DIR__ . '/../public' . $path)) {
    return false;
}
chdir(__DIR__ . '/../public');
require __DIR__ . '/../public/index.php';
