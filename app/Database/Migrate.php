<?php

namespace App\Database;

/**
 * Schema changes, run by `php cli.php db-migrate` (and by every deploy).
 *
 * Each dbCheckN() is idempotent: it looks before it creates. The whole list runs whenever
 * APP_VERSIONS (app/version.php) differs from the number in the table `systemversion`.
 * So a change of the schema is: a new dbCheckN() at the end of the list + a new APP_VERSIONS.
 * A new dbCheck without the version bump is dead code on every database that has already migrated.
 * Never edit an old dbCheck that has run somewhere: add a new one.
 */
class Migrate extends Base {
    public function doMigrations(): array
    {
        $logs = [];
        $logs = array_merge($logs, $this->dbCheck1());
        return $logs;
    }
    /**
     * Everything the site keeps.
     *
     *   users               accounts: customers and admins (is_admin)
     *   pages               static pages at /{slug}/, Markdown, shown in the menu and/or the footer
     *   post_categories     blog categories
     *   posts               blog posts; published_at NULL = draft, in the future = scheduled
     *   product_categories  shop categories
     *   products            the catalogue; price in cents; active = on sale
     *   orders              one per checkout; prices copied in, so later price changes do not touch them
     *   order_items         the lines of an order (name and price copied from the product)
     *   messages            what came through the contact form
     */
    private function dbCheck1(): array
    {
        $logs = [];
        $tables = [
            'users' => "CREATE TABLE `users` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `email` varchar(190) NOT NULL,
                `password_hash` varchar(255) NOT NULL,
                `name` varchar(100) NOT NULL DEFAULT '',
                `is_admin` enum('n','y') NOT NULL DEFAULT 'n',
                `blocked` enum('n','y') NOT NULL DEFAULT 'n',
                `email_confirmed_at` datetime DEFAULT NULL,
                `confirm_hash` char(64) DEFAULT NULL,
                `reset_hash` char(64) DEFAULT NULL,
                `reset_until` datetime DEFAULT NULL,
                `login_failures` int(10) unsigned NOT NULL DEFAULT 0,
                `login_locked_until` datetime DEFAULT NULL,
                `created_at` datetime NOT NULL,
                `last_login_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `email` (`email`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'pages' => "CREATE TABLE `pages` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `slug` varchar(80) NOT NULL,
                `title` varchar(150) NOT NULL,
                `body_md` mediumtext NOT NULL,
                `body_html` mediumtext NOT NULL,
                `meta_description` varchar(300) NOT NULL DEFAULT '',
                `in_menu` enum('n','y') NOT NULL DEFAULT 'n',
                `in_footer` enum('n','y') NOT NULL DEFAULT 'n',
                `published` enum('n','y') NOT NULL DEFAULT 'y',
                `sort` int(11) NOT NULL DEFAULT 0,
                `created_at` datetime NOT NULL,
                `updated_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `slug` (`slug`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'post_categories' => "CREATE TABLE `post_categories` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `slug` varchar(80) NOT NULL,
                `name` varchar(100) NOT NULL,
                `description` varchar(300) NOT NULL DEFAULT '',
                `sort` int(11) NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `slug` (`slug`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'posts' => "CREATE TABLE `posts` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `slug` varchar(120) NOT NULL,
                `title` varchar(200) NOT NULL,
                `excerpt` varchar(400) NOT NULL DEFAULT '',
                `body_md` mediumtext NOT NULL,
                `body_html` mediumtext NOT NULL,
                `cover` varchar(255) NOT NULL DEFAULT '',
                `category_id` int(10) unsigned DEFAULT NULL,
                `author_id` int(10) unsigned DEFAULT NULL,
                `meta_description` varchar(300) NOT NULL DEFAULT '',
                `published_at` datetime DEFAULT NULL,
                `created_at` datetime NOT NULL,
                `updated_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `slug` (`slug`),
                KEY `published` (`published_at`),
                KEY `category` (`category_id`, `published_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'product_categories' => "CREATE TABLE `product_categories` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `slug` varchar(80) NOT NULL,
                `name` varchar(100) NOT NULL,
                `description` varchar(300) NOT NULL DEFAULT '',
                `sort` int(11) NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `slug` (`slug`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'products' => "CREATE TABLE `products` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `slug` varchar(120) NOT NULL,
                `sku` varchar(60) NOT NULL DEFAULT '',
                `name` varchar(150) NOT NULL,
                `category_id` int(10) unsigned DEFAULT NULL,
                `summary` varchar(300) NOT NULL DEFAULT '',
                `description_md` mediumtext NOT NULL,
                `description_html` mediumtext NOT NULL,
                `price` int(10) unsigned NOT NULL DEFAULT 0,
                `compare_price` int(10) unsigned DEFAULT NULL,
                `stock` int(11) NOT NULL DEFAULT 0,
                `image` varchar(255) NOT NULL DEFAULT '',
                `active` enum('n','y') NOT NULL DEFAULT 'y',
                `featured` enum('n','y') NOT NULL DEFAULT 'n',
                `sort` int(11) NOT NULL DEFAULT 0,
                `created_at` datetime NOT NULL,
                `updated_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `slug` (`slug`),
                KEY `category` (`category_id`, `active`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'orders' => "CREATE TABLE `orders` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `number` varchar(20) NOT NULL DEFAULT '',
                `token_hash` char(64) NOT NULL,
                `user_id` int(10) unsigned DEFAULT NULL,
                `email` varchar(190) NOT NULL,
                `name` varchar(100) NOT NULL,
                `phone` varchar(40) NOT NULL DEFAULT '',
                `address` varchar(255) NOT NULL,
                `city` varchar(100) NOT NULL,
                `postcode` varchar(20) NOT NULL,
                `country` char(2) NOT NULL,
                `note` varchar(1000) NOT NULL DEFAULT '',
                `payment` enum('bank','card') NOT NULL DEFAULT 'bank',
                `status` enum('pending','paid','processing','shipped','completed','cancelled') NOT NULL DEFAULT 'pending',
                `subtotal` int(10) unsigned NOT NULL DEFAULT 0,
                `shipping` int(10) unsigned NOT NULL DEFAULT 0,
                `total` int(10) unsigned NOT NULL DEFAULT 0,
                `currency` char(3) NOT NULL,
                `stripe_session` varchar(255) NOT NULL DEFAULT '',
                `stripe_payment` varchar(255) NOT NULL DEFAULT '',
                `admin_note` varchar(1000) NOT NULL DEFAULT '',
                `created_at` datetime NOT NULL,
                `updated_at` datetime NOT NULL,
                `paid_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `user` (`user_id`, `id`),
                KEY `status` (`status`, `id`),
                KEY `token` (`token_hash`),
                KEY `session` (`stripe_session`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'order_items' => "CREATE TABLE `order_items` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `order_id` int(10) unsigned NOT NULL,
                `product_id` int(10) unsigned DEFAULT NULL,
                `name` varchar(150) NOT NULL,
                `sku` varchar(60) NOT NULL DEFAULT '',
                `unit_price` int(10) unsigned NOT NULL,
                `qty` int(10) unsigned NOT NULL,
                `line_total` int(10) unsigned NOT NULL,
                PRIMARY KEY (`id`),
                KEY `order` (`order_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'messages' => "CREATE TABLE `messages` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `name` varchar(100) NOT NULL,
                `email` varchar(190) NOT NULL,
                `subject` varchar(200) NOT NULL DEFAULT '',
                `body` text NOT NULL,
                `ip` varchar(45) NOT NULL DEFAULT '',
                `read_at` datetime DEFAULT NULL,
                `created_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `ip` (`ip`, `created_at`),
                KEY `unread` (`read_at`, `id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($tables as $name => $sql) {
            if (!$this->checkTableExists($name)) {
                $this->executeQuery($sql);
                $logs[] = "table $name created";
            }
        }
        return $logs;
    }
    /** Empties every table of the site (cli.php demo --fresh, local copies only; Cli checks DEVSITE). */
    public function emptyAllTables(): void
    {
        foreach (['order_items', 'orders', 'messages', 'products', 'product_categories', 'posts', 'post_categories', 'pages', 'users'] as $t) {
            $this->executeQuery('TRUNCATE TABLE `' . $t . '`');
        }
    }
    public function checkTableExists($table): bool
    {
        return (bool) $this->getRow("SHOW TABLES LIKE " . $this->string($table));
    }
    public function getVersion()
    {
        if (!$this->checkTableExists('systemversion')) {
            $this->executeQuery("CREATE TABLE `systemversion` (
                `version` varchar(10) NOT NULL,
                `versionlabel` varchar(50) NOT NULL,
                `lastupdate` datetime NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        $row = $this->getRow("SELECT * FROM systemversion");
        return $row ? $row['version'] : 0;
    }
    public function updateVersion($version, $label)
    {
        $this->executeQuery("DELETE FROM systemversion");
        $this->executeQuery("INSERT INTO systemversion SET version=" . $this->string($version) .
            ", versionlabel=" . $this->string($label) . ", lastupdate=UTC_TIMESTAMP()");
    }
}
