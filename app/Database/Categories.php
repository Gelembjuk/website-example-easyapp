<?php

namespace App\Database;

/**
 * Categories of the blog (post_categories) and of the shop (product_categories): the same shape,
 * one class. $kind is 'blog' or 'shop'; the table name comes from KINDS, never from input.
 */
class Categories extends Base {
    public const KINDS = [
        'blog' => ['table' => 'post_categories', 'items' => 'posts'],
        'shop' => ['table' => 'product_categories', 'items' => 'products'],
    ];

    private static function tableOf(string $kind): string
    {
        return self::KINDS[$kind]['table'] ?? throw new \InvalidArgumentException('kind');
    }
    public function get(string $kind, int $id): ?array
    {
        return $this->getRow('SELECT * FROM ' . self::tableOf($kind) . ' WHERE id=' . $this->int($id)) ?: null;
    }
    public function bySlug(string $kind, string $slug): ?array
    {
        return $this->getRow('SELECT * FROM ' . self::tableOf($kind) . ' WHERE slug=' . $this->string($slug)) ?: null;
    }
    /** All of a kind, in order, with how many items each has (all items, also unpublished). */
    public function all(string $kind): array
    {
        $items = self::KINDS[$kind]['items'];
        return $this->getRows('SELECT c.*, (SELECT COUNT(*) FROM ' . $items . ' i WHERE i.category_id=c.id) AS items FROM ' .
            self::tableOf($kind) . ' c ORDER BY c.sort, c.name');
    }
    /** id => name, for select boxes. */
    public function options(string $kind): array
    {
        return array_column($this->getRows('SELECT id, name FROM ' . self::tableOf($kind) . ' ORDER BY sort, name'), 'name', 'id');
    }
    public function save(string $kind, int $id, string $name, string $description, int $sort): int
    {
        $slug = $this->uniqueSlug(self::tableOf($kind), $name, $id);
        $set = 'name=' . $this->string($name) . ', slug=' . $this->string($slug) . ', description=' . $this->string($description) . ', sort=' . $this->int($sort);
        if ($id > 0) {
            $this->executeQuery('UPDATE ' . self::tableOf($kind) . ' SET ' . $set . ' WHERE id=' . $this->int($id));
            return $id;
        }
        $this->executeQuery('INSERT INTO ' . self::tableOf($kind) . ' SET ' . $set);
        return $this->lastId();
    }
    /** Deletes the category; its items stay, without a category. */
    public function delete(string $kind, int $id): void
    {
        $this->executeQuery('UPDATE ' . self::KINDS[$kind]['items'] . ' SET category_id=NULL WHERE category_id=' . $this->int($id));
        $this->executeQuery('DELETE FROM ' . self::tableOf($kind) . ' WHERE id=' . $this->int($id));
    }
}
