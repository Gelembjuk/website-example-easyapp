<?php

namespace App\Controllers\Admin;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Categories;
use \App\Database\Products as ProductsTable;
use \App\Handlers\Markdown;
use \App\Handlers\Upload;

/**
 * Products (module «shop»). Prices are typed as 24.00 and kept as cents (2400).
 *
 *   GET  /admin/products/[?q=&page=]
 *   GET  /admin/products/edit/{id}/      (0 = new)
 *   POST /admin/products/edit/{id}/
 *   POST /admin/products/delete/{id}/    (orders keep their own copy of the name and price)
 */
class Products extends Base {
    protected string $module = 'shop';
    protected string $section = 'products';

    protected function get(string $q = '', int $page = 1)
    {
        $t = ProductsTable::getInstance($this->context);
        $per = 30;
        $page = max(1, $page);
        $present = $this->present();
        $rows = array_map(fn ($p) => $p + ['price_txt' => $present->money((int) $p['price'])], $t->all($q, $per, ($page - 1) * $per));
        return $this->page('products', ['rows' => $rows, 'q' => $q,
            'pager' => \App\Controllers\Blog::pager($page, max(1, (int) ceil($t->countAll($q) / $per)), '/admin/products/', ['q' => $q])], 'Products');
    }
    protected function getEdit()
    {
        $id = $this->id();
        $p = $id ? ProductsTable::getInstance($this->context)->get($id) : null;
        if ($id && !$p) {
            throw new \App\Exceptions\NotFound();
        }
        $v = $p ?: ['id' => 0, 'name' => '', 'slug' => '', 'sku' => '', 'category_id' => '', 'summary' => '', 'description_md' => '', 'price' => 0,
            'compare_price' => null, 'stock' => 0, 'image' => '', 'active' => 'y', 'featured' => 'n', 'sort' => 0];
        $v['price_input'] = $p ? self::decimal((int) $p['price']) : '';
        $v['compare_input'] = $p && $p['compare_price'] ? self::decimal((int) $p['compare_price']) : '';
        return $this->form($v, []);
    }
    private function form(array $v, array $errors)
    {
        return $this->page('product-edit', ['v' => $v, 'errors' => $errors, 'categories' => Categories::getInstance($this->context)->options('shop'),
            'currency' => strtoupper((string) $this->context->config->shop_Currency)], $v['id'] ? 'Edit product' : 'New product');
    }
    /** "24.5" or "24,50" → 2450 cents; null when it is not a price. */
    public static function cents(string $s): ?int
    {
        $s = str_replace([' ', ','], ['', '.'], trim($s));
        return preg_match('/^\d{1,7}(\.\d{1,2})?$/', $s) ? (int) round(((float) $s) * 100) : null;
    }
    public static function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
    protected function postEdit(string $name = '', string $slug = '', string $sku = '', int $category_id = 0, string $summary = '', string $description_md = '',
        string $price_input = '', string $compare_input = '', int $stock = 0, string $active = '', string $featured = '', int $sort = 0, string $remove_image = '')
    {
        $id = $this->id();
        $t = ProductsTable::getInstance($this->context);
        $old = $id ? $t->get($id) : null;
        if ($id && !$old) {
            throw new \App\Exceptions\NotFound();
        }
        $name = trim($name);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'A name is needed (up to 150 characters).';
        }
        $price = self::cents($price_input);
        if ($price === null) {
            $errors['price_input'] = 'A price like 24.00';
        }
        $compare = trim($compare_input) === '' ? null : self::cents($compare_input);
        if (trim($compare_input) !== '' && $compare === null) {
            $errors['compare_input'] = 'A price like 30.00, or leave it empty';
        }
        if ($stock < 0) {
            $errors['stock'] = 'Stock cannot be below 0.';
        }
        [$image, $err] = Upload::getInstance($this->context)->image($this->request->getFile('image'), 'products');
        if ($err !== '') {
            $errors['image'] = $err;
        }
        $v = ['id' => $id, 'name' => $name, 'slug' => $slug, 'sku' => trim($sku), 'category_id' => $category_id, 'summary' => trim($summary),
            'description_md' => $description_md, 'price_input' => $price_input, 'compare_input' => $compare_input, 'stock' => $stock,
            'image' => $old['image'] ?? '', 'active' => $active !== '' ? 'y' : 'n', 'featured' => $featured !== '' ? 'y' : 'n', 'sort' => $sort];
        if ($errors) {
            if ($image !== '') {
                Upload::getInstance($this->context)->delete($image);
            }
            return $this->form($v, $errors);
        }
        $finalImage = $image !== '' ? $image : ($remove_image !== '' ? '' : ($old['image'] ?? ''));
        if ($old && $old['image'] !== $finalImage) {
            Upload::getInstance($this->context)->delete($old['image']);
        }
        $saved = $t->save($id, ['slug' => $t->uniqueSlug('products', trim($slug) !== '' ? $slug : $name, $id), 'sku' => mb_substr($v['sku'], 0, 60), 'name' => $name,
            'category_id' => $category_id ?: null, 'summary' => mb_substr($v['summary'], 0, 300), 'description_md' => $description_md,
            'description_html' => Markdown::getInstance($this->context)->toHtml($description_md), 'price' => $price, 'compare_price' => $compare,
            'stock' => $stock, 'image' => $finalImage, 'active' => $active !== '', 'featured' => $featured !== '', 'sort' => $sort]);
        $this->flash('The product is saved.');
        return new RedirectResponse('/admin/products/edit/' . $saved . '/');
    }
    protected function postDelete()
    {
        $t = ProductsTable::getInstance($this->context);
        $p = $t->get($this->id());
        if ($p) {
            Upload::getInstance($this->context)->delete($p['image']);
            $t->delete((int) $p['id']);
            $this->flash('«' . $p['name'] . '» is deleted.');
        }
        return new RedirectResponse('/admin/products/');
    }
}
