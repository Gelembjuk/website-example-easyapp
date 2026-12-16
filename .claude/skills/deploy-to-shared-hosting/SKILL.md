---
name: deploy-to-shared-hosting
description: "Puts the site online on ordinary shared PHP + MySQL hosting (cPanel, Plesk, Hostinger, DirectAdmin and similar) and updates it later. Use when the user wants to publish or deploy the site, set up hosting, a domain, the database, email sending, cron, HTTPS or Stripe webhooks on the live site, or when the live site shows an error after a deploy."
---

# Deploy to shared hosting

`docs/DEPLOY.md` is the full guide; follow it. This is the order of work.

## First deploy

1. **Ask** (together): hosting company and panel? SSH access (and its host, port, user)? The
   domain? Can the domain's document root be changed (layout A) or is it always `public_html`
   (layout B)? A mailbox for sending? Stripe now or later?
2. **Check the hosting** has PHP 8.1+ (they can choose it in the panel), a MySQL database
   created (name, user, password, host), the mailbox's SMTP details, HTTPS on.
3. **Fill in** `deploy/.env.production` (from `deploy/env.production.example`) and
   `deploy/deploy.env` (from `deploy/deploy.env.example`). Both are git-ignored: never commit
   them, never print the passwords back in chat. `DEVSITE = false`, `DEBUG = false`, `BASEURL`
   with https and the trailing slash. Values with symbols in `"double quotes"`. Check the file
   reads: `php -r 'var_dump(parse_ini_file("deploy/.env.production") !== false);'`.
4. **Test and commit**: `php cli.php test`, `git status` clean (only committed files deploy).
5. **Deploy** with what the hosting allows, always `--dry-run` first and show the user the plan:
   - SSH: `deploy/deploy-ssh.sh --dry-run`, then `deploy/deploy-ssh.sh`.
   - FTP: a `DEPLOY_HOOK_TOKEN` in both files, `.env` uploaded by hand once, then
     `deploy/deploy-ftp.sh`.
   - Neither works: `deploy/build.sh` → `build/release.zip` for the panel's file manager, then
     the hook with curl (docs/DEPLOY.md, Way 3).
6. **An administrator**: SSH `php cli.php admin-create --email=… --password=…`; without SSH,
   register on the site and set `is_admin = 'y'` in phpMyAdmin.
7. **Check together**: home, shop, a product, sign-in, `/admin/`, a test order (bank transfer),
   a contact message, the emails arriving (`php cli.php mail-test --to=…` over SSH).
   `https://…/sitemap.xml` and `/robots.txt` answer.
8. Optional: Stripe (keys + webhook endpoint `/stripe/webhook/`, test card 4242…), the daily
   cron `php …/cli.php cleanup`, the HTTPS redirect in `public/.htaccess`.

## Updates

Change → `php cli.php test` → commit → the same deploy command. Schema changes ship as a new
`dbCheckN` + `APP_VERSIONS` bump; the deploy migrates. Never delete `public/media/`, `storage/`
or `.env` on the server (the scripts do not).

## The live site shows an error

Work through the Troubleshooting table in `docs/DEPLOY.md`. First look at
`storage/logs/error.txt` on the server (SSH `tail -50`, or the panel's file manager). Turn on
`DEBUG = true` only briefly and turn it off again. Say what you change on the live server before
you change it.
