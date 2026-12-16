<?php

namespace App\Controllers;

use \App\Database\Categories;
use \App\Database\Products;

/**
 * The shop (module «shop»).
 *
 *   GET /shop/[?q=&sort=&stock=1&page=]                 products on sale, search and filters
 *   GET /shop/category/{slug}/[?q=&sort=&stock=&page=]  one category
 *   GET /shop/{slug}/                                   a product (admins also see hidden ones, marked)
 */
class Shop extends Base {
    protected string $module = 'shop';
    protected string $section = 'shop';
    public const PER_PAGE = 12;

    protected function get(string $q = '', string $sort = '', string $stock = '', int $page = 1)
    {
        return $this->list(null, $q, $sort, $stock, $page);
    }
    protected function getCategory(string $id = '', string $q = '', string $sort = '', string $stock = '', int $page = 1)
    {
        $cat = Categories::getInstance($this->context)->bySlug('shop', $id);
        if (!$cat) {
            throw new \App\Exceptions\NotFound();
        }
        return $this->list($cat, $q, $sort, $stock, $page);
    }
    private function list(?array $cat, string $q, string $sort, string $stock, int $page)
    {
        $sort = isset(Products::SORTS[$sort]) ? $sort : '';
        $q = mb_substr(trim($q), 0, 100);
        $filter = ['category' => $cat ? (int) $cat['id'] : 0, 'q' => $q, 'sort' => $sort, 'stock' => $stock !== '' ? '1' : ''];
        $products = Products::getInstance($this->context);
        $total = $products->countOnSale($filter);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, $page);
        if ($page > $pages) {
            throw new \App\Exceptions\NotFound();
        }
        $base = $cat ? '/shop/category/' . $cat['slug'] . '/' : '/shop/';
        return $this->page('Shop/index', [
            'products' => array_map([$this->present(), 'product'], $products->onSale($filter, self::PER_PAGE, ($page - 1) * self::PER_PAGE)),
            'total' => $total, 'category' => $cat, 'categories' => Categories::getInstance($this->context)->all('shop'),
            'f' => ['q' => $q, 'sort' => $sort, 'stock' => $filter['stock']], 'base' => $base,
            'sorts' => ['' => 'Featured', 'new' => 'Newest', 'price' => 'Price: low to high', 'price-desc' => 'Price: high to low', 'name' => 'Name'],
            'pager' => Blog::pager($page, $pages, $base, ['q' => $q, 'sort' => $sort, 'stock' => $filter['stock']]),
            // a search result page is not worth indexing
            'NOINDEX' => $q !== '' ? '1' : '',
        ], ($cat ? $cat['name'] . ' · ' : '') . 'Shop' . ($page > 1 ? ' · page ' . $page : ''), $cat && $cat['description'] !== '' ? $cat['description'] : '');
    }
    protected function getProduct(string $slug = '')
    {
        $admin = $this->context->isAdmin();
        $p = Products::getInstance($this->context)->bySlug($slug, $admin);
        if (!$p) {
            throw new \App\Exceptions\NotFound();
        }
        $present = $this->present();
        $product = $present->product($p);
        $config = $this->context->config;
        $image = $product['image'] !== '' ? $config->absoluteBase() . $product['image'] : '';
        $jsonld = json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'sku' => $p['sku'],
            'description' => $p['summary'], 'image' => $image ?: null,
            'offers' => ['@type' => 'Offer', 'price' => number_format((int) $p['price'] / 100, 2, '.', ''), 'priceCurrency' => strtoupper((string) $config->shop_Currency),
                'availability' => (int) $p['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url' => $config->absoluteBase() . '/shop/' . $p['slug'] . '/']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        return $this->page('Shop/product', [
            'product' => $product, 'html' => $p['description_html'], 'hidden' => $p['active'] !== 'y',
            'related' => array_map([$present, 'product'], Products::getInstance($this->context)->related($p, 4)),
            'max' => min(\App\Handlers\Cart::MAX_QTY, max(1, (int) $p['stock'])), 'csrf' => $this->csrf(),
            'edit' => $admin ? '/admin/products/edit/' . $p['id'] . '/' : '',
            'JSONLD' => $jsonld, 'OG_TYPE' => 'product', 'OG_IMAGE' => $image, 'NOINDEX' => $p['active'] !== 'y' ? '1' : '',
        ], $p['name'], $p['summary']);
    }
}
