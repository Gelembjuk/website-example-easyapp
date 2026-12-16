# Website template: EasyApp (plain PHP + MySQL)

A complete small-business website that runs on any cheap shared PHP hosting:

- **Shop**: catalogue with categories, search and sorting; cart; checkout; payment by bank transfer
  and/or card (Stripe Checkout); stock that can never be oversold; order emails; a secret order
  link for buyers without an account; order history for those with one.
- **Blog**: posts in Markdown, categories, drafts and scheduled posts, RSS.
- **Static pages** (About, Delivery, Privacy, Terms ...) in Markdown, in the menu and/or the footer.
- **Contact form** with spam protection and no captcha.
- **Accounts**: registration with email confirmation, sign-in with lockout, password reset.
- **Admin panel** at `/admin/`: orders, products, posts, pages, categories, messages, users.
- **SEO**: clean addresses, sitemap.xml, robots.txt, canonical, OpenGraph, JSON-LD.
- Blog, shop and contact form are **switched on and off in `.env`**.
- Demo content: an imaginary ceramics studio, in English.

Built the EasyApp way: `public/index.php` → `app/Action.php` (router) → `app/Controllers`
→ `app/Handlers` (the business rules) → `app/Database` (SQL), Smarty templates in
`resources/views`, settings in `.env`, the command line in `cli.php`. No build step, no Node,
no framework to learn beyond a few hundred lines. See `docs/ARCHITECTURE.md`.

The same site built with Laravel: https://github.com/Gelembjuk/website-example-laravel

## What it needs

**On the hosting:** PHP 8.1+ with mysqli, curl, gd, fileinfo, mbstring (all standard), and one
MySQL or MariaDB database. No SSH, no Composer and no cron needed (they help if you have them).

**On your computer:** PHP 8.1+, MySQL/MariaDB, Composer, git. For deploying: bash with rsync
(SSH hosting) or lftp (FTP hosting); on Windows, Git Bash.

## Start

```bash
git clone https://github.com/Gelembjuk/website-example-easyapp.git mysite
cd mysite
composer install --working-dir=src
php cli.php setup     # .env, the database, the tables and the demo content
php cli.php serve     # http://127.0.0.1:8080/
```

Sign in at `/login/` as `admin@example.com` / `password`; the admin panel is `/admin/`.
Letters the site "sends" on your computer are shown at `/devmail/`.

`php cli.php` with no command lists the commands: migrations, status, creating admins, a test
letter, cleanup, tests.

### Windows

The simplest way: install **XAMPP** (https://www.apachefriends.org, PHP 8.1 or newer: it brings
PHP and MariaDB), **Git for Windows** (it brings Git Bash) and **Composer**
(https://getcomposer.org/Composer-Setup.exe, point it at `C:\xampp\php\php.exe`). Start MySQL in
the XAMPP Control Panel. Then run the commands above in Git Bash or PowerShell. In `.env`
the XAMPP database is `DATABASE_USER = root` with an empty password, which is the default.

### macOS / Linux

macOS: XAMPP as above, or `brew install php mariadb composer` and `brew services start mariadb`.
Linux: the system's `php-cli php-mysql php-curl php-gd php-mbstring`, `mariadb-server` and composer.

## Tests

```bash
php cli.php test
```

They start the site on a separate database (`<DATABASE_NAME>_test`) and drive it like a browser:
pages, cart and checkout, stock under two buyers, the admin panel and who may enter it, accounts,
lockout and reset, the contact form's spam rules, the Stripe webhook signature, the deploy hook,
switching modules off. GitHub Actions runs them on every push.

## Put it online

`docs/DEPLOY.md`, step by step: hosting with SSH (`deploy/deploy-ssh.sh`), FTP only
(`deploy/deploy-ftp.sh`), or a zip for the hosting panel's file manager (`deploy/build.sh`).

## Make it yours

Working with Claude Code or another AI agent: say what your site is, and it follows
`AGENTS.md` and the skills in `.claude/skills/` (new site from this template, a new content type,
deploying). By hand: the name and switches in `.env`, colours at the top of `public/css/site.css`,
texts in `resources/views/`, content in the admin panel.

## License

MIT
