<?php

namespace App\Controllers;

/**
 * GET /{slug}/ — a static page (About, Delivery, Privacy ...), written in Admin → Pages.
 * Every address no other controller takes ends here; no such page = 404.
 * An admin also sees an unpublished page, marked.
 */
class Page extends Base {
    protected function get(string $slug = '')
    {
        $p = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) ? \App\Database\Pages::getInstance($this->context)->bySlug($slug) : null;
        $admin = $this->context->isAdmin();
        if (!$p || ($p['published'] !== 'y' && !$admin)) {
            throw new \App\Exceptions\NotFound();
        }
        $this->section = 'page-' . $p['slug'];
        return $this->page('Page/view', ['page' => $p, 'html' => $p['body_html'], 'edit' => $admin ? '/admin/pages/edit/' . $p['id'] . '/' : '',
            'NOINDEX' => $p['published'] !== 'y' ? '1' : ''],
            $p['title'], $p['meta_description'] !== '' ? $p['meta_description'] : \App\Handlers\Present::plain($p['body_html']));
    }
    /** Anything that reaches here with a POST or an unknown method: 404 like any missing page. */
    protected function post()
    {
        throw new \App\Exceptions\NotFound();
    }
    protected function beforePostAction()
    {
    }
}
