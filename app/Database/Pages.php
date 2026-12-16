<?php

namespace App\Database;

/** Static pages at /{slug}/. body_html is rendered from body_md once, on save (Handlers\Markdown). */
class Pages extends Base {
    /**
     * Addresses a page may not take: the site's own sections. A page with one of these slugs
     * would never be reached (Action routes the word to its controller first).
     */
    public const RESERVED = ['admin', 'api', 'blog', 'shop', 'cart', 'checkout', 'order', 'contact', 'login', 'register',
        'me', 'stripe', 'deploy', 'devmail', 'media', 'img', 'css', 'js', 'sitemap', 'robots', 'feed', 'search'];

    private ?array $nav = null;

    public function get(int $id): ?array
    {
        return $this->getRow('SELECT * FROM pages WHERE id=' . $this->int($id)) ?: null;
    }
    public function bySlug(string $slug): ?array
    {
        return $this->getRow('SELECT * FROM pages WHERE slug=' . $this->string($slug)) ?: null;
    }
    public function all(): array
    {
        return $this->getRows('SELECT * FROM pages ORDER BY sort, title');
    }
    public function published(): array
    {
        return $this->getRows("SELECT id, slug, title, updated_at FROM pages WHERE published='y' ORDER BY sort, title");
    }
    /** ['menu' => [[slug, title]...], 'footer' => [...]] for the layout. One query per request. */
    public function navigation(): array
    {
        if ($this->nav === null) {
            $this->nav = ['menu' => [], 'footer' => []];
            foreach ($this->getRows("SELECT slug, title, in_menu, in_footer FROM pages WHERE published='y' AND (in_menu='y' OR in_footer='y') ORDER BY sort, title") as $p) {
                $item = ['slug' => $p['slug'], 'title' => $p['title']];
                if ($p['in_menu'] === 'y') {
                    $this->nav['menu'][] = $item;
                }
                if ($p['in_footer'] === 'y') {
                    $this->nav['footer'][] = $item;
                }
            }
        }
        return $this->nav;
    }
    /** Insert ($id 0) or update; returns the id. $d: slug, title, body_md, body_html, meta_description, in_menu, in_footer, published, sort. */
    public function save(int $id, array $d): int
    {
        $set = 'slug=' . $this->string($d['slug']) . ', title=' . $this->string($d['title']) .
            ', body_md=' . $this->string($d['body_md']) . ', body_html=' . $this->string($d['body_html']) .
            ', meta_description=' . $this->string($d['meta_description']) . ', in_menu=' . $this->yn($d['in_menu']) .
            ', in_footer=' . $this->yn($d['in_footer']) . ', published=' . $this->yn($d['published']) .
            ', sort=' . $this->int($d['sort']) . ', updated_at=NOW()';
        if ($id > 0) {
            $this->executeQuery('UPDATE pages SET ' . $set . ' WHERE id=' . $this->int($id));
            return $id;
        }
        $this->executeQuery('INSERT INTO pages SET ' . $set . ', created_at=NOW()');
        return $this->lastId();
    }
    public function delete(int $id): void
    {
        $this->executeQuery('DELETE FROM pages WHERE id=' . $this->int($id));
    }
    public function count(): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM pages');
    }
    public function slugTaken(string $slug, int $exceptId): bool
    {
        return (bool) $this->getValue('SELECT COUNT(*) FROM pages WHERE slug=' . $this->string($slug) . ' AND id<>' . $this->int($exceptId));
    }
}
