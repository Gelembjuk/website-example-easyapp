---
name: new-site-from-template
description: "Turns this template into a specific person's website. Use when the user describes the site they want (a bakery, a portfolio, a club, a small shop...), asks to rename, rebrand or restyle the template, to remove or switch off the blog, shop or contact form, to change the language or currency, or to replace the demo content with their own. Covers the interview, branding, modules, language, content, and checking the result."
---

# Make this template someone's site

The template is a working site. Change it step by step and keep it working: `php cli.php test`
after each step that touches PHP or templates. Keep the patterns in `AGENTS.md`: the person
will come back and ask for more.

## 0. Make sure it runs here first

Check `php -v` (8.1+), that `php -m` lists mysqli, curl, gd, mbstring, fileinfo, that MySQL or
MariaDB runs, and `composer -V` (or `src/composer.phar`). If something is missing, tell the user
what to install and wait: Windows → XAMPP + Git for Windows + Composer-Setup; macOS → XAMPP, or
Homebrew `php mariadb composer`; Linux → the system packages (README.md, "Start").
Then `composer install --working-dir=src`, `php cli.php setup`, `php cli.php serve`, and check the
demo opens at http://127.0.0.1:8080/ before changing anything.

## 1. Ask first, in one go

Unless the user already said, ask these together (default in brackets) and wait:

1. What is the site, its name, a one-line tagline?
2. Which parts: blog, shop, contact form? (all three) Static pages are always there.
3. Language of the site? (English)
4. For a shop: currency (EUR), countries it delivers to, shipping fee and free-shipping
   threshold, bank transfer and/or card through Stripe?
5. Colours and logo: a logo (SVG best)? A brand colour? A font?
6. Which pages: About, Delivery, Privacy, Terms ... anything else?
7. Hosting: do they have one? With SSH? (decides the deploy way later)

Do not invent facts about their business. Leave clearly marked placeholders where text is missing.

## 2. Name and settings

- `.env`, `.env.example`, `deploy/env.production.example`: `SITE_NAME`, `SITE_TAGLINE`,
  `SITE_DESCRIPTION`, `SITE_ADMIN_EMAIL`, `MAIL_FROM_ADDRESS`, `SITE_MODULE_*`, `SHOP_*`, `TIMEZONE`.
- The defaults in `app/Config.php` to match (`.env` wins, the defaults document the intent).
- `src/composer.json`: `name` and `description`.

## 3. Branding

- Colours and fonts: the variables at the top of `public/css/site.css` (`--accent` is the brand
  colour: white text on it must be readable, `--accent-soft` a pale version of it). Fonts:
  system fonts by default (fast, no external requests). A web font: put the `.woff2` files in
  `public/fonts/`, add `@font-face` at the top of the CSS, change `--font` / `--font-head`.
- Logo: the text `.brand` in `resources/views/_outer/default.htm`; replace it with
  `<img src="/img/logo.svg" alt="{$SITE}" height="36">` when they have one. Favicon: `public/favicon.svg`.
- Home page: `resources/views/Root/home.htm` (hero, featured products, latest posts); the hero
  picture `public/img/demo/hero.svg`.
- Emails: the colours in `Handlers\Mailer::layout()`.

Look at the pages after each change (screenshot if you have a browser tool, also ~390 px wide).

## 4. Modules

- Not needed (now): `SITE_MODULE_<NAME> = false` in all three env files. Done: menus, sitemap,
  admin and addresses follow.
- Delete code only if the user asks for it, then: the controllers (`Controllers\Blog`,
  `Admin\Posts` ...), their lines in `Action::PUBLIC/ADMIN`, templates, the test groups.
  Leave the tables (a dbCheck that has run must not change).

## 5. Language

The site has no translation layer: texts are English in
- the templates `resources/views/**` (all of them, including `Admin/` if the owner wants it),
- messages in controllers and handlers (`grep -rn "'[A-Z][a-z]" app/Controllers app/Handlers`:
  validation errors, flash messages, email texts in `Handlers\Shop`, `Auth`, `Contact`, `Mailer`),
- `Handlers\Countries` (country names), `Database\Orders::STATUSES` (status names),
  `Present::date()` (month names), `<html lang="en">` in both layouts, the demo content.

Translate them in place. Keep the tests passing: some checks look for English phrases; update
those strings in `tests/run.php` to the new ones. Several languages at once is a feature, not a
setting: discuss it first (URL prefixes, translated columns), do not start it unasked.

## 6. Content

- Demo content is `Handlers\Demo` (`php cli.php demo --fresh`, local only). Rewrite it to look
  like the user's site, so the local copy is a realistic preview.
- Real content goes in through the admin panel after deploying. If they want their pages ready
  on day one, write them into the demo and copy them in through the admin panel, or ask.
- Legal pages (Privacy, Terms): write sensible drafts, mark them for the owner to check, say so.
  You are not their lawyer.
- Product pictures: square works best; the admin panel takes JPEG/PNG/WebP up to 8 MB.

## 7. New features

For each new kind of thing (events, menu, team, gallery, bookings...), follow the
`add-content-type` skill. For anything bigger, agree on a short plan with the user first.

## 8. Finish

- `php cli.php test` passes; `storage/logs/error.txt` is empty.
- Click through: home, each module, a page, sign-in, `/admin/` (admin@example.com / password),
  a test order, a contact message (`/devmail/` shows the letters).
- Replace `README.md` with a short README for *their* site (what it is, how to run it, how to
  deploy: point to `docs/DEPLOY.md`). Keep `docs/`, `AGENTS.md`, the skills.
- Commit. If the project was cloned from the template's GitHub, they push to a repository of
  their own: `git remote set-url origin <their repo>`.
- Next is usually putting it online: the `deploy-to-shared-hosting` skill.
