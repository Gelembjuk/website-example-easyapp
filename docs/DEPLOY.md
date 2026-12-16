# Putting the site online

The site runs on ordinary **shared hosting with PHP and MySQL**: the cheap kind with a control
panel such as cPanel, Plesk, DirectAdmin or hPanel. No server of your own, no Composer, Node or
cron on the server: everything is built on your computer and uploaded.

If you work with Claude Code, say "deploy the site": it follows the `deploy-to-shared-hosting`
skill and asks you for the details below.

## What the hosting must have

| Need | Where to look in the panel |
|---|---|
| **PHP 8.1 or newer** with mysqli, curl, gd, fileinfo, mbstring (standard everywhere) | "PHP version" / "Select PHP version" |
| **A MySQL or MariaDB database** | "MySQL databases" |
| **HTTPS** | "SSL/TLS" / "Let's Encrypt" |
| **Apache or LiteSpeed** (reads `.htaccess`); nginx needs the rule at the end | usually so |
| A mailbox to send email from | "Email accounts" |
| SSH access (recommended, not required) | "SSH access" / "Terminal" |
| Cron (optional) | "Cron jobs" |

## The two layouts

Keep the site **outside** the folder the domain shows, so `.env` and the code can never be downloaded:

```
/home/you/site/            <- the site (DEPLOY_PATH)
/home/you/site/public/     <- what the domain should show
```

**A. The domain can point at a folder you choose** (cPanel "Domains", Plesk "Hosting settings",
hPanel "Websites"): set the domain's *document root* to `/home/you/site/public`. Leave
`DEPLOY_PUBLIC_PATH` empty. Best choice.

**B. The domain always shows `public_html`**: the site goes to `/home/you/site`, and
`DEPLOY_PUBLIC_PATH=/home/you/public_html`. The deploy copies the contents of `public/` there and
writes an `index.php` that loads the site from `/home/you/site` (`deploy/public_html/index.php`).
Uploaded pictures then go to `public_html/media/`.

Never upload the whole project *into* `public_html`. (If it happens anyway, the `.htaccess` files
in the project root and in `storage/` refuse to serve the code and `.env`, but do not rely on it.)

## First time

1. **Database.** In the panel create a database and a user with all rights on it. Note the
   name, user, password and host (usually `localhost`).
2. **Mailbox.** Create e.g. `hello@yourdomain`. Its SMTP server, port and password are shown in
   the panel ("Connect devices" / "Mail client setup").
3. **Settings.** `cp deploy/env.production.example deploy/.env.production` and fill it in:
   `BASEURL` (with https:// and the trailing `/`), the database, the mailbox (`MAIL_*`),
   `SITE_ADMIN_EMAIL`, shop settings. Keep `DEVSITE = false`, `DEBUG = false`. The values follow
   PHP's ini rules: a password with symbols goes in `"double quotes"`.
4. **Deploy settings.** `cp deploy/deploy.env.example deploy/deploy.env` and fill it in.
5. **Commit** (only committed files are deployed), then run one of the three ways below.
6. **An administrator.** With SSH: `php cli.php admin-create --email=you@… --password=…` in the
   site's folder. Without SSH: register on the live site at `/register/`, then in the panel's
   phpMyAdmin set `is_admin` to `y` in your row of the table `users`.
7. Open the site, sign in, check `/admin/`, place a test order, send a test message.

### Way 1: SSH (best)

```bash
deploy/deploy-ssh.sh --dry-run    # what would be uploaded
deploy/deploy-ssh.sh
```

Builds, uploads with rsync, uploads `deploy/.env.production` as `.env` the first time, runs
`php cli.php db-migrate`, clears the compiled templates and checks that the home page answers.
`.env`, `storage/` and `public/media/` on the server are never overwritten or deleted.

Check your SSH login first: `ssh -p PORT user@host`. A key is more comfortable than a password
(`ssh-copy-id`). On a host with several PHP versions set `DEPLOY_PHP` to the 8.1+ one; `which php`
and `ls /usr/local/bin/php*` or `/opt/cpanel/ea-php*/root/usr/bin/php` show them.

### Way 2: FTP only

Needs `lftp` (macOS `brew install lftp`, Ubuntu `apt install lftp`). Make a token:

```bash
php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'
```

and put the same value into `DEPLOY_HOOK_TOKEN` in **both** `deploy/deploy.env` and
`deploy/.env.production`. Upload `deploy/.env.production` once by hand as `.env` into the site's
folder (FTP program or the panel's file manager). Then:

```bash
deploy/deploy-ftp.sh
```

Without SSH nobody can run `php cli.php` on the server, so the script calls
`POST https://yoursite/deploy/hook/` with the token: the site migrates its database and clears its
compiled templates itself. With an empty or short token the hook does not exist (404).
For layout B, FTP does not show the real disk path: set `DEPLOY_PATH` to it (the panel shows the
home folder, e.g. `/home/username`, so `/home/username/site`).

### Way 3: a zip, by hand

```bash
deploy/build.sh
```

makes `build/release.zip`. Upload it with the panel's file manager into the site's folder and
extract it; upload `.env` with a `DEPLOY_HOOK_TOKEN` in it; then call the deploy hook once from
your computer:

```bash
curl -X POST -H "X-Deploy-Token: YOUR_TOKEN" https://yoursite/deploy/hook/
```

It creates the tables. On later updates upload and extract again, **without** deleting
`public/media/`, `storage/` and `.env`, and call the hook again.

## Updating

Change, test (`php cli.php test`), commit, run the same deploy command. A change of the database
always comes with a new `dbCheckN` and a new `APP_VERSIONS` (docs/ARCHITECTURE.md); the deploy runs it.

## Stripe (card payments)

1. Stripe dashboard → Developers → API keys: the secret key into `STRIPE_SECRET` (`sk_test_…`
   to try, `sk_live_…` for real money).
2. Developers → Webhooks → Add endpoint `https://yoursite/stripe/webhook/` with the events
   `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
   `checkout.session.async_payment_failed`, `checkout.session.expired`. Its signing secret
   (`whsec_…`) goes into `STRIPE_WEBHOOK_SECRET`.
3. Edit `.env` on the server, place a test order with the card `4242 4242 4242 4242`.

## Cron (optional)

Daily: `php /home/you/site/cli.php cleanup`: cancels card orders left unpaid for a day (their
stock goes back) and deletes read messages older than a year. Without cron, Stripe's own
"expired" event cancels most of them anyway.

## HTTPS

Turn on the free certificate in the panel. Then send everyone to https: remove the `#` before
the three lines near the top of `public/.htaccess` (and deploy).

## Troubleshooting

| What you see | Look at |
|---|---|
| "No settings file (.env)" | `.env` is missing in the site's folder (not in `public/`) |
| "The .env file has a line PHP cannot read" | a value with spaces/symbols not in `"quotes"`, or a `#` comment (use `;`) |
| A calm "Something went wrong" page | `storage/logs/error.txt` on the server; `DEBUG = true` for a minute shows details |
| 500 from the server itself, no site page | PHP version below 8.1, or `storage/` not writable (`chmod -R 775 storage`) |
| 404 on every page but the home page | `.htaccess` not read: Apache `AllowOverride All`, or nginx (below) |
| Emails do not arrive | `php cli.php mail-test --to=you@…`; check `MAIL_*`, try port 587 + `tls`; look in spam |
| Pictures fail to upload | `public/media/` (layout B: `public_html/media/`) not writable |
| The admin panel is 404 | the account is not an admin: `php cli.php user-admin --email=…` |

nginx (rare on shared hosting): `try_files $uri /index.php?$query_string;` in the site's `location /`.
