<?php

namespace App\Database;

/**
 * The catalogue. Prices are integer cents (price 2400 = 24.00). active = 'n' hides a product
 * from the shop but keeps it for old orders. stock is how many can still be sold.
 */
class Products extends Base {
    private const SELECT = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM products p LEFT JOIN product_categories c ON c.id=p.category_id';

    /** How the shop list may be sorted: key => ORDER BY (fixed strings, never input). */
    public const SORTS = [
        '' => 'p.featured DESC, p.sort, p.name',
        'new' => 'p.id DESC',
        'price' => 'p.price, p.name',
        'price-desc' => 'p.price DESC, p.name',
        'name' => 'p.name',
    ];

    public function get(int $id): ?array
    {
        return $this->getRow(self::SELECT . ' WHERE p.id=' . $this->int($id)) ?: null;
    }
    public function bySlug(string $slug, bool $any = false): ?array
    {
        return $this->getRow(self::SELECT . ' WHERE p.slug=' . $this->string($slug) . ($any ? '' : " AND p.active='y'")) ?: null;
    }
    /** Products on sale. $f: category (id), q (search), sort (a SORTS key), stock ('1' = in stock only). */
    public function onSale(array $f, int $limit, int $offset): array
    {
        $order = self::SORTS[$f['sort'] ?? ''] ?? self::SORTS[''];
        return $this->getRows(self::SELECT . $this->filter($f) . ' ORDER BY ' . $order . ' LIMIT ' . (int) $offset . ',' . (int) $limit);
    }
    public function countOnSale(array $f): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM products p' . $this->filter($f));
    }
    private function filter(array $f): string
    {
        $w = ["p.active='y'"];
        if (!empty($f['category'])) {
            $w[] = 'p.category_id=' . $this->int($f['category']);
        }
        if (trim((string) ($f['q'] ?? '')) !== '') {
            $like = $this->string('%' . addcslashes(trim($f['q']), '%_') . '%');
            $w[] = '(p.name LIKE ' . $like . ' OR p.summary LIKE ' . $like . ' OR p.description_md LIKE ' . $like . ')';
        }
        if (!empty($f['stock'])) {
            $w[] = 'p.stock > 0';
        }
        return ' WHERE ' . implode(' AND ', $w);
    }
    public function featured(int $limit): array
    {
        return $this->getRows(self::SELECT . " WHERE p.active='y' AND p.featured='y' ORDER BY p.sort, p.id LIMIT " . (int) $limit);
    }
    public function related(array $product, int $limit): array
    {
        return $this->getRows(self::SELECT . " WHERE p.active='y' AND p.id<>" . $this->int($product['id']) .
            ($product['category_id'] ? ' AND p.category_id=' . $this->int($product['category_id']) : '') . ' ORDER BY p.featured DESC, RAND() LIMIT ' . (int) $limit);
    }
    /** id => row for the given ids (active or not). */
    public function byIds(array $ids): array
    {
        return array_column($this->getRows(self::SELECT . ' WHERE p.id IN (' . $this->ids($ids) . ')'), null, 'id');
    }
    /** The same, locked until the transaction ends: two checkouts cannot sell the last piece twice. */
    public function lockByIds(array $ids): array
    {
        return array_column($this->getRows('SELECT * FROM products WHERE id IN (' . $this->ids($ids) . ') FOR UPDATE'), null, 'id');
    }
    public function changeStock(int $id, int $delta): void
    {
        $this->executeQuery('UPDATE products SET stock=stock+(' . $this->int($delta) . ') WHERE id=' . $this->int($id));
    }
    /** The admin's list. */
    public function all(string $q, int $limit, int $offset): array
    {
        return $this->getRows(self::SELECT . $this->adminWhere($q) . ' ORDER BY p.active DESC, c.sort, p.sort, p.name LIMIT ' . (int) $offset . ',' . (int) $limit);
    }
    public function countAll(string $q): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM products p' . $this->adminWhere($q));
    }
    private function adminWhere(string $q): string
    {
        if (trim($q) === '') {
            return '';
        }
        $like = $this->string('%' . addcslashes(trim($q), '%_') . '%');
        return ' WHERE p.name LIKE ' . $like . ' OR p.sku LIKE ' . $like;
    }
    public function lowStock(int $below, int $limit): array
    {
        return $this->getRows("SELECT id, name, stock FROM products WHERE active='y' AND stock < " . $this->int($below) . ' ORDER BY stock, name LIMIT ' . (int) $limit);
    }
    /** Insert ($id 0) or update. $d: slug, sku, name, category_id, summary, description_md, description_html, price, compare_price, stock, image, active, featured, sort. */
    public function save(int $id, array $d): int
    {
        $set = 'slug=' . $this->string($d['slug']) . ', sku=' . $this->string($d['sku']) . ', name=' . $this->string($d['name']) .
            ', category_id=' . ($d['category_id'] ? $this->int($d['category_id']) : 'NULL') . ', summary=' . $this->string($d['summary']) .
            ', description_md=' . $this->string($d['description_md']) . ', description_html=' . $this->string($d['description_html']) .
            ', price=' . $this->int($d['price']) . ', compare_price=' . ($d['compare_price'] ? $this->int($d['compare_price']) : 'NULL') .
            ', stock=' . $this->int($d['stock']) . ', image=' . $this->string($d['image']) . ', active=' . $this->yn($d['active']) .
            ', featured=' . $this->yn($d['featured']) . ', sort=' . $this->int($d['sort']) . ', updated_at=NOW()';
        if ($id > 0) {
            $this->executeQuery('UPDATE products SET ' . $set . ' WHERE id=' . $this->int($id));
            return $id;
        }
        $this->executeQuery('INSERT INTO products SET ' . $set . ', created_at=NOW()');
        return $this->lastId();
    }
    /** Products that are in orders are hidden instead (the orders keep their own copy of name and price anyway). */
    public function delete(int $id): void
    {
        $this->executeQuery('UPDATE order_items SET product_id=NULL WHERE product_id=' . $this->int($id));
        $this->executeQuery('DELETE FROM products WHERE id=' . $this->int($id));
    }
    public function count(): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM products');
    }
}
