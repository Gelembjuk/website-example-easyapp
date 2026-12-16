<?php

namespace App\Handlers;

use \App\Database\Categories;
use \App\Database\Orders;
use \App\Database\Pages;
use \App\Database\Posts;
use \App\Database\Products;
use \App\Database\Users;

/**
 * The demo content: a small ceramics studio with a shop, a blog and pages, two accounts and a few
 * orders and messages. `php cli.php demo` loads it into an EMPTY database, and only where
 * DEVSITE = true: it must never land on a live site (its accounts have the password "password").
 *
 * When the template becomes someone's site, the new-site skill replaces it with their content.
 */
class Demo extends Handler {
    public function load(): array
    {
        if (!$this->context->config->devSite) {
            throw new \Exception('The demo content is only for a local copy (DEVSITE = true in .env). This looks like a live site.');
        }
        if (Users::getInstance($this->context)->count() > 0 || Products::getInstance($this->context)->count() > 0) {
            throw new \Exception('The database already has content. The demo goes only into an empty one (php cli.php demo --fresh empties it first).');
        }
        $log = [];
        $users = Users::getInstance($this->context);
        $admin = $users->create('admin@example.com', 'password', 'Ada Admin');
        $users->setAdmin($admin, true);
        $users->markConfirmed($admin);
        $customer = $users->create('customer@example.com', 'password', 'Chris Customer');
        $users->markConfirmed($customer);
        $log[] = 'accounts: admin@example.com and customer@example.com, password "password"';

        $md = Markdown::getInstance($this->context);
        $this->pages($md);
        $log[] = 'pages: about, delivery, privacy, terms';
        $this->blog($md, $admin);
        $log[] = 'blog: 2 categories, 12 posts, 1 draft, 1 scheduled';
        $this->shop($md, $customer);
        $log[] = 'shop: 4 categories, 11 products, 6 orders';
        $messages = \App\Database\Messages::getInstance($this->context);
        $messages->create('Maria', 'maria@example.com', 'Custom order?', "Hello! Could you make a set of six mugs in the green glaze for a wedding in June?\n\nThank you, Maria", '127.0.0.1');
        $messages->create('Tom', 'tom@example.com', '', 'Do you ship to Switzerland? It is not in the list at the checkout.', '127.0.0.1');
        $log[] = 'messages: 2';
        return $log;
    }
    private function pages(Markdown $md): void
    {
        $pages = [
            ['about', 'About us', true, true, <<<'MD'
                We are a small studio that makes things by hand and writes about how they are made.

                This page is a **static page**: it is written in the admin panel (Pages) in Markdown, and it
                appears at its own address, here `/about/`. Pages can be shown in the main menu, in the
                footer, both or neither.

                ## What you can put here

                - Who you are and what you do
                - Opening hours and where to find you
                - Anything that does not change often
                MD],
            ['delivery', 'Delivery and returns', false, true, <<<'MD'
                ## Delivery

                Orders ship within two working days. Delivery costs a flat fee, and it is free above the
                amount shown in the cart.

                ## Returns

                You can return anything within 14 days of delivery. Write to us through the contact form
                with your order number.
                MD],
            ['privacy', 'Privacy policy', false, true, <<<'MD'
                *Replace this text with your own privacy policy before the site goes live.*

                ## What we store

                - Your account: name, email and password (hashed).
                - Your orders: what you bought and where it was delivered.
                - Messages you send through the contact form. Read messages are deleted after a year.

                We use a session cookie to keep you signed in and to remember your cart. We do not use
                tracking or advertising cookies.
                MD],
            ['terms', 'Terms and conditions', false, true, '*Replace this text with your own terms and conditions before the site goes live.*'],
        ];
        foreach ($pages as $i => [$slug, $title, $menu, $footer, $body]) {
            Pages::getInstance($this->context)->save(0, ['slug' => $slug, 'title' => $title, 'body_md' => $body, 'body_html' => $md->toHtml($body),
                'meta_description' => '', 'in_menu' => $menu, 'in_footer' => $footer, 'published' => true, 'sort' => $i]);
        }
    }
    private function blog(Markdown $md, int $author): void
    {
        $cats = Categories::getInstance($this->context);
        $news = $cats->save('blog', 0, 'News', 'What is new in the studio.', 0);
        $guides = $cats->save('blog', 0, 'Guides', 'How the parts of this site work.', 1);
        $posts = [
            [$news, 'Welcome to the new site', 30, <<<'MD'
                This site is built from an **EasyApp website template**: a blog, a shop, static pages,
                a contact form and an admin panel, on plain PHP and MySQL.

                Everything you see here (posts, products, pages) is demo content. Sign in to the admin
                panel at `/admin/` (admin@example.com / password) and change it.

                ## What is inside

                - **Blog** with categories, drafts, scheduled posts and an RSS feed
                - **Shop** with a cart, checkout, bank transfer or card payments (Stripe), and order emails
                - **Pages** like About or Privacy, edited in the admin panel
                - **Contact form** with spam protection
                - **Accounts** with email confirmation and password reset
                MD],
            [$guides, 'Writing posts in Markdown', 20, <<<'MD'
                Posts and pages are written in [Markdown](https://commonmark.org/help/), a simple way to
                format text:

                - `## Heading` makes a heading
                - `**bold**` makes **bold** text, `*italic*` makes *italic*
                - a line starting with `-` is a list item
                - `[text](https://example.com)` is a link

                > Raw HTML typed into a post is shown as text, not run. That keeps the site safe
                > even if someone's admin account is used to paste a script.

                A post with no publish date is a **draft**. A post with a date in the future is
                **scheduled**: it appears by itself when the time comes.
                MD],
            [$guides, 'How the shop works', 12, <<<'MD'
                Add products in the admin panel under **Products**: a name, a price, the stock and a
                picture. A product that is not "on sale" is hidden from the shop.

                ## An order, step by step

                1. The customer fills the cart and goes to the checkout.
                2. The prices are taken from the database again and the stock is reserved: two customers
                   can never buy the last item twice.
                3. The customer gets a confirmation email, and you get a "new order" email.
                4. With **bank transfer**, you mark the order as paid in the admin panel when the money
                   arrives. With **card payment (Stripe)**, Stripe tells the site and the order is marked
                   as paid by itself.
                5. You move the order through *Processing → Shipped → Completed*.
                MD],
            [$guides, 'Putting the site online', 5, <<<'MD'
                The site runs on ordinary PHP + MySQL hosting: the kind most hosting companies sell for
                a few euros a month. You do not need a server of your own, and nothing has to run in the
                background: emails are sent the moment something happens.

                The repository has a step-by-step guide in `docs/DEPLOY.md`, and scripts in `deploy/`
                that build the site and upload it, by SSH or by FTP.
                MD],
        ];
        $store = Posts::getInstance($this->context);
        $save = function (int $cat, string $title, ?string $when, string $body) use ($store, $md, $author) {
            $store->save(0, ['slug' => $store->uniqueSlug('posts', $title), 'title' => $title, 'excerpt' => '', 'body_md' => $body,
                'body_html' => $md->toHtml($body), 'cover' => '', 'category_id' => $cat, 'author_id' => $author, 'meta_description' => '', 'published_at' => $when]);
        };
        foreach ($posts as [$cat, $title, $days, $body]) {
            $save($cat, $title, date('Y-m-d H:i:s', strtotime("-$days days")), $body);
        }
        $filler = ['A new glaze: forest green', 'Open studio weekend', 'Behind the wheel: throwing a bowl', 'Why stoneware?',
            'The kiln is fired again', 'Packing pottery so it arrives whole', 'Three ways to use a bud vase', 'Our clay comes from …'];
        foreach ($filler as $i => $title) {
            $save($news, $title, date('Y-m-d H:i:s', strtotime('-' . (40 + $i * 9) . ' days')),
                "A short demo post, so the list has pages to flip through.\n\nEvery post can have a cover picture, a category and its own description for search engines.");
        }
        $save($news, 'A draft nobody sees yet', null, 'Drafts are visible only to administrators.');
        $save($news, 'Scheduled: the spring collection', date('Y-m-d H:i:s', strtotime('+10 days')), 'This post appears on the site by itself in ten days.');
    }
    private function shop(Markdown $md, int $customer): void
    {
        $catalogue = [
            'Mugs' => [
                ['Morning Mug', 2400, 'A big, heavy mug for the first coffee of the day. Holds 400 ml.', true, 'mug'],
                ['Espresso Cup', 1600, 'Small, thick-walled, keeps the espresso hot.', false, 'mug'],
                ['Travel Tumbler', 2900, 'Stoneware tumbler with a cork lid.', true, 'mug'],
            ],
            'Bowls' => [
                ['Breakfast Bowl', 2200, 'Deep enough for porridge, wide enough for salad.', false, 'bowl'],
                ['Serving Bowl', 5400, 'A large bowl for the middle of the table.', true, 'bowl'],
                ['Nesting Bowls (set of 3)', 6900, 'Three sizes that stack into one.', false, 'bowl'],
            ],
            'Plates' => [
                ['Dinner Plate', 2600, 'A 27 cm plate with a matte glaze and a glossy rim.', false, 'plate'],
                ['Side Plate', 1800, 'For bread, cake or a small salad.', false, 'plate'],
            ],
            'Vases' => [
                ['Bud Vase', 1900, 'For a single flower or a few twigs.', true, 'vase'],
                ['Tall Vase', 7800, 'Hand-thrown, 35 cm tall.', false, 'vase'],
            ],
        ];
        $cats = Categories::getInstance($this->context);
        $products = Products::getInstance($this->context);
        $n = 0;
        foreach (array_keys($catalogue) as $sort => $catName) {
            $catId = $cats->save('shop', 0, $catName, '', $sort);
            foreach ($catalogue[$catName] as $i => [$name, $price, $summary, $featured, $shape]) {
                $n++;
                $body = "Every piece is made by hand, so each one is a little different.\n\n- Stoneware, fired at 1240 °C\n- Dishwasher safe\n- Made in our studio";
                $products->save(0, ['slug' => $products->uniqueSlug('products', $name), 'sku' => sprintf('EX-%03d', $n), 'name' => $name, 'category_id' => $catId,
                    'summary' => $summary, 'description_md' => $body, 'description_html' => $md->toHtml($body), 'price' => $price,
                    'compare_price' => $name === 'Serving Bowl' ? 6500 : null, 'stock' => $name === 'Tall Vase' ? 0 : 12,
                    'image' => 'img/demo/' . $shape . '-' . (($n % 2) + 1) . '.svg', 'active' => true, 'featured' => $featured, 'sort' => $i]);
            }
        }
        $products->save(0, ['slug' => 'prototype-mug', 'sku' => 'EX-099', 'name' => 'Prototype Mug (hidden)', 'category_id' => null, 'summary' => 'Not on sale: hidden products stay in the admin panel only.',
            'description_md' => '', 'description_html' => '', 'price' => 2000, 'compare_price' => null, 'stock' => 3, 'image' => '', 'active' => false, 'featured' => false, 'sort' => 99]);

        // A few orders in different states, so the admin panel has something to show.
        $orders = Orders::getInstance($this->context);
        $all = array_values($products->onSale(['stock' => '1'], 50, 0));
        $names = [['Chris Customer', 'customer@example.com'], ['Chris Customer', 'customer@example.com'], ['Chris Customer', 'customer@example.com'],
            ['Jana Novak', 'jana@example.com'], ['Leon Weber', 'leon@example.com'], ['Olena Koval', 'olena@example.com']];
        foreach ($names as $i => [$name, $email]) {
            $lines = [];
            $subtotal = 0;
            foreach ([$all[($i * 3) % count($all)], $all[($i * 3 + 4) % count($all)]] as $k => $p) {
                $qty = $k + 1;
                $lines[] = ['product_id' => (int) $p['id'], 'name' => $p['name'], 'sku' => $p['sku'], 'unit_price' => (int) $p['price'], 'qty' => $qty];
                $subtotal += (int) $p['price'] * $qty;
            }
            $shipping = Shop::getInstance($this->context)->shipping($subtotal);
            [$id] = $orders->create(['user_id' => $i < 3 ? $customer : null, 'email' => $email, 'name' => $name, 'phone' => '', 'address' => 'Example Street ' . ($i + 1),
                'city' => 'Berlin', 'postcode' => '10115', 'country' => 'DE', 'note' => '', 'payment' => $i % 2 ? 'card' : 'bank', 'subtotal' => $subtotal,
                'shipping' => $shipping, 'total' => $subtotal + $shipping, 'currency' => strtoupper((string) $this->context->config->shop_Currency)], $lines);
            $status = ['completed', 'shipped', 'paid', 'paid', 'pending', 'pending'][$i];
            if ($status !== 'pending') {
                $orders->markPaid($id, 'demo');
                if ($status !== 'paid') {
                    $orders->setStatus($id, 'paid', $status);
                }
            }
            $this->backdate($id, 6 - $i);
        }
    }
    private function backdate(int $orderId, int $days): void
    {
        // Demo only: spread the orders over the last week.
        (new class($this->context) extends \App\Database\Base {
            public function run(int $id, int $days): void
            {
                $this->executeQuery('UPDATE orders SET created_at=DATE_SUB(NOW(), INTERVAL ' . (int) $days . ' DAY), paid_at=IF(paid_at IS NULL, NULL, DATE_SUB(NOW(), INTERVAL ' . (int) $days . ' DAY)) WHERE id=' . (int) $id);
            }
        })->run($orderId, $days);
    }
}
