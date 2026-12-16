<?php

/**
 * The part of `php cli.php setup` that must run before the site can start: the .env file and the
 * database itself. Then it runs the migrations and, on a local copy, loads the demo content.
 */
function setup_before_app(string $root): bool
{
    $env = $root . '/.env';
    if (!is_file($env)) {
        copy($root . '/.env.example', $env);
        echo "Created .env from .env.example (a local copy: DEVSITE = true). Edit it if your database is not root without a password on 127.0.0.1.\n";
    }
    $c = parse_ini_file($env);
    if ($c === false) {
        echo "error: .env has a line PHP cannot read. Values with spaces or symbols need \"double quotes\".\n";
        return false;
    }
    $c = array_change_key_case($c, CASE_LOWER);
    $name = (string) ($c['database_name'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        echo "error: set DATABASE_NAME in .env (letters, digits and _ only).\n";
        return false;
    }
    if (!empty($c['database_port'])) {
        ini_set('mysqli.default_port', (string) $c['database_port']);
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $db = @mysqli_connect((string) ($c['database_host'] ?? '127.0.0.1'), (string) ($c['database_user'] ?? 'root'), (string) ($c['database_password'] ?? ''));
    if (!$db) {
        echo "error: cannot connect to MySQL: " . mysqli_connect_error() . "\n";
        echo "Is MySQL / MariaDB running (in XAMPP: start MySQL)? Are DATABASE_HOST, DATABASE_USER and DATABASE_PASSWORD in .env right?\n";
        return false;
    }
    if (!mysqli_query($db, 'CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')) {
        echo "error: cannot create the database $name: " . mysqli_error($db) . "\n";
        echo "On hosting, create it in the control panel and put its name in .env.\n";
        return false;
    }
    mysqli_close($db);
    echo "Database $name is there.\n";
    $php = escapeshellarg(PHP_BINARY);
    $cli = escapeshellarg($root . '/cli.php');
    passthru("$php $cli db-migrate", $code);
    if ($code !== 0) {
        return false;
    }
    if (!empty($c['devsite'])) {
        passthru("$php $cli demo", $code);
    }
    echo "\nReady. Start the site with:  php cli.php serve\n";
    return true;
}
