<?php

namespace App;

/**
 * Per-deployment settings, read from `.env` (see `.env.example`).
 *
 * Every key in `.env` is matched to a property here without case: `DATABASE_NAME` lands in
 * `$database_Name`, `SITE_MODULE_SHOP` in `$site_Module_Shop`. A key that matches nothing is
 * dropped silently, so a new setting needs a property here first.
 *
 * `.env` is read with parse_ini_file(): `true` becomes "1", `false` becomes "", and a value with
 * spaces or symbols must be in "double quotes".
 */
class Config extends \Gelembjuk\EasyApp\Config {
    /** The site's name: the header, page titles, emails. Env: SITE_NAME */
    public $site_Name = 'Example Studio';
    public $site_Tagline = 'Handmade ceramics, a shop and a blog';
    public $site_Description = 'A small studio that makes ceramics by hand and writes about it.';
    /** Where contact-form messages and new-order emails go. Env: SITE_ADMIN_EMAIL */
    public $site_Admin_Email = 'hello@example.com';
    /** Modules: a module that is off answers 404 and leaves the menus, the sitemap and the admin. */
    public $site_Module_Blog = '1';
    public $site_Module_Shop = '1';
    public $site_Module_Contact = '1';

    /** The site's address with https:// and a trailing slash. Links in emails and the sitemap use it. */
    public $baseURL = '';
    /** true on a local copy: the demo content may be loaded, /devmail/ shows the letters. */
    public $devSite = false;
    public $debug = false;
    public $timezone = 'UTC';

    /** EUR, GBP, USD ... (ISO 4217). Money is kept in cents everywhere. */
    public $shop_Currency = 'EUR';
    public $shop_Shipping_Flat_Rate = '490';
    /** A subtotal at or above this ships for free (cents). 0 = never free. */
    public $shop_Free_Shipping_From = '5000';
    /** Two-letter country codes the shop delivers to, comma separated. */
    public $shop_Shipping_Countries = 'DE,AT,PL,UA,GB,FR,NL,CZ';
    public $shop_Bank_Transfer = '1';
    /** Shown to the customer after a bank-transfer order and in the email. "\n" makes a new line. */
    public $shop_Bank_Details = 'Example Bank\nIBAN: DE00 0000 0000 0000 0000 00\nBIC: EXAMPLEXXX';

    /** Card payments through Stripe Checkout. Empty secret = no card payments. */
    public $stripe_Secret = '';
    public $stripe_Webhook_Secret = '';

    /**
     * How email leaves the site (Handlers\Mailer):
     *   smtp   the mailbox of your hosting (MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD)
     *   mail   PHP's mail(), when the hosting allows nothing else
     *   file   written to storage/mail/ (or MAIL_DIR): a local copy, nothing is sent
     */
    public $mail_Mailer = 'file';
    public $mail_Host = '';
    public $mail_Port = '465';
    /** ssl (port 465) or tls (port 587) */
    public $mail_Encryption = 'ssl';
    public $mail_Username = '';
    public $mail_Password = '';
    public $mail_From_Address = 'hello@example.com';
    public $mail_Dir = '';

    /** For hosting without SSH: deploy/deploy-ftp.sh calls /deploy/hook/ with it. Empty = the hook is off. */
    public $deploy_Hook_Token = '';

    public $database_Host = '127.0.0.1';
    /** Empty = 3306. (mysqli takes the port from its php.ini setting, which initialize.php sets.) */
    public $database_Port = '';
    public $database_User = 'root';
    public $database_Password = '';
    public $database_Name = '';

    public function getDatabaseSettings(): array
    {
        return [
            'engine' => 'mysqli',
            'user' => $this->database_User,
            'password' => $this->database_Password,
            'database' => $this->database_Name,
            'host' => $this->database_Host,
            'connectioncharset' => 'utf8mb4',
            'namescharset' => 'utf8mb4',
            // NOW() in SQL and date() in PHP must agree (login lock, scheduled posts, stale orders):
            // the connection takes PHP's offset (TIMEZONE in .env), whatever zone the MySQL server is in.
            'initqueries' => ["SET time_zone = '" . date('P') . "'"],
        ];
    }
    public function module(string $name): bool
    {
        return (bool) match ($name) {
            'blog' => $this->site_Module_Blog,
            'shop' => $this->site_Module_Shop,
            'contact' => $this->site_Module_Contact,
            default => false,
        };
    }
    /** @return list<string> */
    public function shippingCountries(): array
    {
        return array_values(array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', (string) $this->shop_Shipping_Countries))));
    }
    public function bankDetails(): string
    {
        return str_replace('\n', "\n", (string) $this->shop_Bank_Details);
    }
    public function absoluteBase(): string
    {
        return rtrim((string) $this->baseURL, '/');
    }
}
