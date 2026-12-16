<?php

namespace App\Controllers\Admin;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Categories as CategoriesTable;

/**
 * Categories of the blog and of the shop; ?kind=blog|shop says which.
 *
 *   GET  /admin/categories/?kind=shop
 *   GET  /admin/categories/edit/{id}/?kind=shop     (0 = new)
 *   POST /admin/categories/edit/{id}/               kind, name, description, sort
 *   POST /admin/categories/delete/{id}/             kind (the items stay, without a category)
 */
class Categories extends Base {
    protected string $section = 'categories';

    private function kind(string $kind): string
    {
        $kind = $kind === 'blog' ? 'blog' : 'shop';
        if (!$this->context->config->module($kind)) {
            throw new \App\Exceptions\NotFound();
        }
        $this->section = $kind === 'blog' ? 'blog-categories' : 'shop-categories';
        return $kind;
    }
    protected function get(string $kind = 'shop')
    {
        $kind = $this->kind($kind);
        return $this->page('categories', ['kind' => $kind, 'rows' => CategoriesTable::getInstance($this->context)->all($kind)],
            ($kind === 'blog' ? 'Blog' : 'Shop') . ' categories');
    }
    protected function getEdit(string $kind = 'shop')
    {
        $kind = $this->kind($kind);
        $id = $this->id();
        $c = $id ? CategoriesTable::getInstance($this->context)->get($kind, $id) : ['id' => 0, 'name' => '', 'description' => '', 'sort' => 0];
        if (!$c) {
            throw new \App\Exceptions\NotFound();
        }
        return $this->page('category-edit', ['kind' => $kind, 'v' => $c, 'error' => ''], $id ? 'Edit category' : 'New category');
    }
    protected function postEdit(string $kind = 'shop', string $name = '', string $description = '', int $sort = 0)
    {
        $kind = $this->kind($kind);
        $id = $this->id();
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            return $this->page('category-edit', ['kind' => $kind, 'v' => ['id' => $id, 'name' => $name, 'description' => $description, 'sort' => $sort],
                'error' => 'A name is needed (up to 100 characters).'], 'Category');
        }
        CategoriesTable::getInstance($this->context)->save($kind, $id, $name, mb_substr(trim($description), 0, 300), $sort);
        $this->flash('«' . $name . '» is saved.');
        return new RedirectResponse('/admin/categories/?kind=' . $kind);
    }
    protected function postDelete(string $kind = 'shop')
    {
        $kind = $this->kind($kind);
        CategoriesTable::getInstance($this->context)->delete($kind, $this->id());
        $this->flash('The category is deleted.');
        return new RedirectResponse('/admin/categories/?kind=' . $kind);
    }
}
