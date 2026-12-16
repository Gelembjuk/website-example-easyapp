<?php

namespace App\Database;

/**
 * Blog posts. A post is public when published_at is set and not in the future:
 * NULL = draft, a future date = scheduled (it appears by itself when the time comes).
 */
class Posts extends Base {
    private const PUBLIC = 'p.published_at IS NOT NULL AND p.published_at <= NOW()';
    private const SELECT = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.name AS author_name
        FROM posts p LEFT JOIN post_categories c ON c.id=p.category_id LEFT JOIN users u ON u.id=p.author_id';

    public function get(int $id): ?array
    {
        return $this->getRow(self::SELECT . ' WHERE p.id=' . $this->int($id)) ?: null;
    }
    /** A public post by its slug; $any = also drafts and scheduled ones (for admins). */
    public function bySlug(string $slug, bool $any = false): ?array
    {
        return $this->getRow(self::SELECT . ' WHERE p.slug=' . $this->string($slug) . ($any ? '' : ' AND ' . self::PUBLIC)) ?: null;
    }
    public function published(int $categoryId, int $limit, int $offset): array
    {
        return $this->getRows(self::SELECT . ' WHERE ' . self::PUBLIC . ($categoryId ? ' AND p.category_id=' . $this->int($categoryId) : '') .
            ' ORDER BY p.published_at DESC, p.id DESC LIMIT ' . (int) $offset . ',' . (int) $limit);
    }
    public function countPublished(int $categoryId = 0): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM posts p WHERE ' . self::PUBLIC . ($categoryId ? ' AND p.category_id=' . $this->int($categoryId) : ''));
    }
    /** The admin's list: everything, newest first, with the state. */
    public function all(string $q, int $limit, int $offset): array
    {
        return $this->getRows(self::SELECT . $this->where($q) . ' ORDER BY (p.published_at IS NULL) DESC, p.published_at DESC, p.id DESC LIMIT ' . (int) $offset . ',' . (int) $limit);
    }
    public function countAll(string $q): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM posts p' . $this->where($q));
    }
    private function where(string $q): string
    {
        return trim($q) === '' ? '' : ' WHERE p.title LIKE ' . $this->string('%' . addcslashes(trim($q), '%_') . '%');
    }
    /** Insert ($id 0) or update. $d: slug, title, excerpt, body_md, body_html, cover, category_id, author_id, meta_description, published_at. */
    public function save(int $id, array $d): int
    {
        $set = 'slug=' . $this->string($d['slug']) . ', title=' . $this->string($d['title']) . ', excerpt=' . $this->string($d['excerpt']) .
            ', body_md=' . $this->string($d['body_md']) . ', body_html=' . $this->string($d['body_html']) . ', cover=' . $this->string($d['cover']) .
            ', category_id=' . ($d['category_id'] ? $this->int($d['category_id']) : 'NULL') .
            ', meta_description=' . $this->string($d['meta_description']) . ', published_at=' . $this->datetime($d['published_at']) . ', updated_at=NOW()';
        if ($id > 0) {
            $this->executeQuery('UPDATE posts SET ' . $set . ' WHERE id=' . $this->int($id));
            return $id;
        }
        $this->executeQuery('INSERT INTO posts SET ' . $set . ', author_id=' . ($d['author_id'] ? $this->int($d['author_id']) : 'NULL') . ', created_at=NOW()');
        return $this->lastId();
    }
    public function delete(int $id): void
    {
        $this->executeQuery('DELETE FROM posts WHERE id=' . $this->int($id));
    }
    public function count(): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM posts');
    }
}
