<?php

/**
 * The site's command line: php cli.php <command> [--option=value ...]
 * Run it without a command for the list. Works the same on Windows, macOS and Linux.
 */

$command = $argv[1] ?? null;

$commands = [
    'setup' => ['', "First run on a computer: .env from .env.example (if there is none), the database (created if missing), the tables, and the demo content on a local copy"],
    'serve' => ['', "serve [--port=8080]: run the site on http://127.0.0.1:8080/ with PHP's own web server (local only)"],
    'db-migrate' => ['dbmigrate', "Create or update the tables (--force runs every check again). Every deploy runs it."],
    'status' => ['status', "Versions, settings that matter, and how much there is of everything"],
    'demo' => ['demo', "Load the demo content into an empty database (only where DEVSITE = true). --fresh empties the database first"],
    'admin-create' => ['admincreate', "admin-create --email=… --password=… [--name=…]: a new administrator (or make an existing account one)"],
    'user-admin' => ['useradmin', "user-admin --email=… [--off=y]: make an account an administrator (or not)"],
    'user-password' => ['userpassword', "user-password --email=… --password=…: set someone's password"],
    'mail-test' => ['mailtest', "mail-test --to=…: one test letter, sent the way the site sends them (MAIL_MAILER)"],
    'test' => ['', "Run the tests (tests/run.php) on a separate database: test [group ...] [--keep]"],
    'cleanup' => ['cleanup', "Cancel card orders left unpaid for a day (their stock goes back), delete read messages older than a year. Optional daily cron"],
];

if (!$command || !isset($commands[$command])) {
    echo "Commands (php cli.php <command>):\n\n";
    foreach ($commands as $name => [, $help]) {
        echo "  $name\n    $help\n\n";
    }
    exit($command ? 1 : 0);
}

$data = [];
foreach (array_slice($argv, 2) as $arg) {
    if (preg_match('!^--([a-z_-]+)(?:=(.*))?$!s', $arg, $m)) {
        $data[str_replace('-', '_', $m[1])] = $m[2] ?? 'y';
    }
}

if ($command === 'serve') {
    $port = (int) ($data['port'] ?? 8080);
    echo "The site: http://127.0.0.1:$port/  (Ctrl+C stops it)\n";
    passthru(escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg(__DIR__ . '/public') . ' ' . escapeshellarg(__DIR__ . '/tools/devserver.php'), $code);
    exit($code);
}

if ($command === 'test') {
    passthru(implode(' ', array_map('escapeshellarg', array_merge([PHP_BINARY, __DIR__ . '/tests/run.php'], array_slice($argv, 2)))), $code);
    exit($code);
}

if ($command === 'setup') {
    require __DIR__ . '/tools/setup.php';
    exit(setup_before_app(__DIR__) ? 0 : 1);
}

/**
 * $action is of type \App\Action
 */
$action = require_once(__DIR__ . '/app/initialize.php');

$data['command'] = $commands[$command][0];
$input = new \Gelembjuk\EasyApp\Request\CommandLine('DO', $data);
$action->context->withActionInitiator(\App\Controllers\Cli::ACTION_INITIATOR_CLI);

$presenter = $action->
    withDefaultController(\App\Controllers\Cli::class)->
    withRequest($input)->
    action();

echo $presenter->getContent() . "\n";
exit($presenter->getHttpStatusCode() >= 400 ? 1 : 0);
