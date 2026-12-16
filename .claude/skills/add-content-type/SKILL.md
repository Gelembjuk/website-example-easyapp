---
name: add-content-type
description: "Adds a new kind of content or a new section to the site, end to end: database table, model, admin screens, public pages, sitemap, menu and tests. Use when the user wants events, recipes, a team page, a portfolio or gallery, testimonials, FAQs, a menu card, job offers, or any new list of things that an admin edits and visitors see."
---

# Add a new kind of content

Example: **events** (title, date, place, text, picture). Copy the blog: `posts` is the closest
pattern for dated items, `products` for items with a price, `pages` for a single page.

Agree the fields with the user first (one short list), then:

1. **Table.** `app/Database/Migrate.php`: `dbCheck2()` (the next number) creating `events`
   only if missing (`checkTableExists`), utf8mb4, `created_at`/`updated_at`. Add it to
   `doMigrations()`. **Raise `APP_VERSIONS`** in `app/version.php` (YYYYMMDDNN, larger than now).
   Run `php cli.php db-migrate` and see the table created.
2. **Table class.** `app/Database/Events.php` extends `Base`, like `Posts`: `get`, `bySlug`,
   `published(limit, offset)`, `countPublished`, `all(q, …)` for the admin, `save(id, array)`,
   `delete`. Values only through `$this->string()/int()/yn()`. Slugs with `uniqueSlug('events', …)`.
3. **Admin.** `app/Controllers/Admin/Events.php` like `Admin\Posts` (list, `getEdit`, `postEdit`
   with validation and redirect, `postDelete`), templates `resources/views/Admin/events.htm` and
   `event-edit.htm` (every form with the `csrf` field), Markdown through `Handlers\Markdown`,
   pictures through `Handlers\Upload`. Register `'events' => …` in `Action::ADMIN` and add the
   menu line in `_outer/admin.htm`.
4. **Public pages.** `app/Controllers/Events.php` (`get` = list with `Blog::pager`, `getItem`
   or a short form `/events/{slug}/` added in `Action` next to `blog`), templates
   `resources/views/Events/*.htm`. Add `'events'` to `Action::PUBLIC` **and** to
   `Database\Pages::RESERVED`. Title, description, JSON-LD (`Event` for events) like `Blog::getPost`.
5. **Menu and sitemap.** The link in `_outer/default.htm`; the URLs in `Controllers\Seo` sitemap.
6. **Optional module.** If it should be switchable: `SITE_MODULE_EVENTS` in `Config` (property
   `$site_Module_Events`), `Config::module()`, `.env.example`, `deploy/env.production.example`,
   `protected string $module = 'events'` in both controllers, `{if $MODULES.events}` in menus,
   `MODULES` in `Base::beforePresenting`.
7. **Demo content.** A few realistic items in `Handlers\Demo`.
8. **Tests.** A group in `tests/run.php`: the list and an item answer 200, a draft/hidden one is
   404 for visitors, the admin can create one (CSRF, validation errors), a customer gets 404 in
   the admin section, it is in the sitemap. `php cli.php test` must pass in full.
9. Look at the pages (wide and narrow), then commit.
