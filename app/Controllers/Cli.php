<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Present\RawPresenter as RawPresenter;
use \App\Database\Users;

/** The commands of cli.php (the list and their help text are in cli.php). Only from the command line. */
class Cli extends Base {
    const ACTION_INITIATOR_CLI = 'cli';

    protected function afterConstructor()
    {
        parent::afterConstructor();
        $this->context->withPresentFormat(RawPresenter::OUTPUT_FORMAT);
        if ($this->context->actionInitiator != self::ACTION_INITIATOR_CLI) {
            throw new \Exception('Only command line calls are allowed');
        }
    }
    protected function beforeAction()
    {
    }
    protected function beforePostAction()
    {
    }
    protected function exceptionToResponse(\Exception $e): ?\Gelembjuk\EasyApp\Response\Response
    {
        return new \Gelembjuk\EasyApp\Response\ErrorResponse($e->getMessage(), null, 500);
    }
    protected function get()
    {
        throw new \Exception('GET is not for the command line');
    }
    private function users(): Users
    {
        return Users::getInstance($this->context);
    }
    private function user(string $email): array
    {
        $u = $this->users()->byEmail($email);
        if (!$u) {
            throw new \Exception("there is no account $email");
        }
        return $u;
    }
    protected function doDbmigrate(bool $force = false)
    {
        return implode("\n", \App\Handlers\DBMigrate::getInstance($this->context)->migrate($force));
    }
    protected function doStatus()
    {
        $c = $this->context->config;
        $db = \App\Database\Migrate::getInstance($this->context);
        $orders = \App\Database\Orders::getInstance($this->context)->countByStatus();
        $lines = [
            'Site:        ' . $c->site_Name . '  ' . ($c->baseURL ?: '(BASEURL is not set)'),
            'Code:        ' . APP_VERSIONS . ' (' . APP_VERSION_LABEL . '), database: ' . $db->getVersion() . (($db->getVersion() == APP_VERSIONS) ? '' : '  → run php cli.php db-migrate'),
            'PHP:         ' . PHP_VERSION,
            'Mode:        ' . ($c->devSite ? 'local copy (DEVSITE)' : 'live') . ($c->debug ? ', DEBUG on' : ''),
            'Modules:     ' . implode(', ', array_filter(['blog', 'shop', 'contact'], fn ($m) => $c->module($m))) ?: 'none',
            'Email:       ' . $c->mail_Mailer . ($c->mail_Mailer === 'smtp' ? ' ' . $c->mail_Host . ':' . $c->mail_Port : '') . ', owner: ' . $c->site_Admin_Email,
            'Payments:    ' . implode(', ', \App\Handlers\Shop::getInstance($this->context)->paymentMethods()) . (str_starts_with((string) $c->stripe_Secret, 'sk_test_') ? ' (Stripe TEST mode)' : ''),
            'Users:       ' . $this->users()->count() . ' (admins: ' . count($this->users()->admins()) . ')',
            'Content:     ' . \App\Database\Pages::getInstance($this->context)->count() . ' pages, ' . \App\Database\Posts::getInstance($this->context)->count() . ' posts, ' .
                \App\Database\Products::getInstance($this->context)->count() . ' products',
            'Orders:      ' . ($orders ? implode(', ', array_map(fn ($s, $n) => "$s $n", array_keys($orders), $orders)) : 'none'),
            'Messages:    ' . \App\Database\Messages::getInstance($this->context)->unread() . ' unread',
        ];
        return implode("\n", $lines);
    }
    protected function doDemo(bool $fresh = false)
    {
        if ($fresh) {
            if (!$this->context->config->devSite) {
                throw new \Exception('--fresh empties the database: only on a local copy (DEVSITE = true).');
            }
            \App\Database\Migrate::getInstance($this->context)->emptyAllTables();
        }
        return implode("\n", \App\Handlers\Demo::getInstance($this->context)->load()) . "\n\nSign in at /login/ as admin@example.com / password, the admin panel is /admin/.";
    }
    protected function doAdmincreate(string $email = '', string $password = '', string $name = '')
    {
        $u = $this->users()->byEmail($email);
        if ($u) {
            $this->users()->setAdmin((int) $u['id'], true);
            return "$email already had an account: it is an administrator now (the password is unchanged)";
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
            throw new \Exception('Usage: php cli.php admin-create --email=… --password=… (10 characters or more) [--name=…]');
        }
        $id = $this->users()->create($email, $password, trim($name) !== '' ? trim($name) : (string) strtok($email, '@'));
        $this->users()->setAdmin($id, true);
        $this->users()->markConfirmed($id);
        return "administrator $email created: sign in at " . $this->context->config->absoluteBase() . '/login/';
    }
    protected function doUseradmin(string $email = '', string $off = '')
    {
        $u = $this->user($email);
        $this->users()->setAdmin((int) $u['id'], $off !== 'y');
        return "$email is " . ($off === 'y' ? 'no longer an administrator' : 'an administrator');
    }
    protected function doUserpassword(string $email = '', string $password = '')
    {
        $u = $this->user($email);
        if (strlen($password) < 10) {
            throw new \Exception('Usage: php cli.php user-password --email=… --password=… (10 characters or more)');
        }
        $this->users()->finishReset((int) $u['id'], $password);
        return "password changed for $email";
    }
    protected function doMailtest(string $to = '')
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \Exception('Usage: php cli.php mail-test --to=you@example.com');
        }
        $m = \App\Handlers\Mailer::getInstance($this->context);
        $m->send($to, 'Test letter from ' . $this->context->config->site_Name, $m->layout('It works', ['This letter was sent by php cli.php mail-test.', 'Mailer: ' . $this->context->config->mail_Mailer]));
        return $this->context->config->mail_Mailer === 'file' ? 'written to ' . $m->fileDir() . ' (MAIL_MAILER = file: nothing leaves this computer)' : "sent to $to";
    }
    protected function doCleanup()
    {
        $n = \App\Handlers\Shop::getInstance($this->context)->cancelStale();
        $m = \App\Database\Messages::getInstance($this->context)->deleteOldRead();
        return "unpaid card orders cancelled: $n\nold read messages deleted: $m";
    }
}
