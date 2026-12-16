<?php

namespace App\Controllers\Admin;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Pages as PagesTable;
use \App\Handlers\Markdown;
use \App\Handlers\Present;

/**
 * Static pages: About, Delivery, Privacy ... at /{slug}/.
 *
 *   GET  /admin/pages/
 *   GET  /admin/pages/edit/{id}/      (0 = new)
 *   POST /admin/pages/edit/{id}/
 *   POST /admin/pages/delete/{id}/
 */
class Pages extends Base {
    protected string $section = 'pages';

    protected function get()
    {
        return $this->page('pages', ['rows' => PagesTable::getInstance($this->context)->all()], 'Pages');
    }
    protected function getEdit()
    {
        $id = $this->id();
        $p = $id ? PagesTable::getInstance($this->context)->get($id) : null;
        if ($id && !$p) {
            throw new \App\Exceptions\NotFound();
        }
        return $this->form($p ?: ['id' => 0, 'title' => '', 'slug' => '', 'body_md' => '', 'meta_description' => '', 'in_menu' => 'n', 'in_footer' => 'n',
            'published' => 'y', 'sort' => 0], []);
    }
    private function form(array $v, array $errors)
    {
        return $this->page('page-edit', ['v' => $v, 'errors' => $errors], $v['id'] ? 'Edit page' : 'New page');
    }
    protected function postEdit(string $title = '', string $slug = '', string $body_md = '', string $meta_description = '', string $in_menu = '',
        string $in_footer = '', string $published = '', int $sort = 0)
    {
        $id = $this->id();
        $t = PagesTable::getInstance($this->context);
        if ($id && !$t->get($id)) {
            throw new \App\Exceptions\NotFound();
        }
        $title = trim($title);
        $slug = Present::slug(trim($slug) !== '' ? $slug : $title);
        $errors = [];
        if ($title === '' || mb_strlen($title) > 150) {
            $errors['title'] = 'A title is needed (up to 150 characters).';
        }
        if ($slug === '') {
            $errors['slug'] = 'The address needs Latin letters or digits.';
        } elseif (in_array($slug, PagesTable::RESERVED, true)) {
            $errors['slug'] = '/' . $slug . '/ is taken by the site itself. Choose another address.';
        } elseif ($t->slugTaken($slug, $id)) {
            $errors['slug'] = 'Another page already has the address /' . $slug . '/.';
        }
        $v = ['id' => $id, 'title' => $title, 'slug' => $slug, 'body_md' => $body_md, 'meta_description' => trim($meta_description),
            'in_menu' => $in_menu !== '' ? 'y' : 'n', 'in_footer' => $in_footer !== '' ? 'y' : 'n', 'published' => $published !== '' ? 'y' : 'n', 'sort' => $sort];
        if ($errors) {
            return $this->form($v, $errors);
        }
        $saved = $t->save($id, ['slug' => $slug, 'title' => $title, 'body_md' => $body_md, 'body_html' => Markdown::getInstance($this->context)->toHtml($body_md),
            'meta_description' => mb_substr($v['meta_description'], 0, 300), 'in_menu' => $in_menu !== '', 'in_footer' => $in_footer !== '',
            'published' => $published !== '', 'sort' => $sort]);
        $this->flash('The page is saved.');
        return new RedirectResponse('/admin/pages/edit/' . $saved . '/');
    }
    protected function postDelete()
    {
        $t = PagesTable::getInstance($this->context);
        $p = $t->get($this->id());
        if ($p) {
            $t->delete((int) $p['id']);
            $this->flash('«' . $p['title'] . '» is deleted.');
        }
        return new RedirectResponse('/admin/pages/');
    }
}
