<?php

namespace App\Controllers\Admin;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Categories;
use \App\Database\Posts as PostsTable;
use \App\Handlers\Markdown;
use \App\Handlers\Present;
use \App\Handlers\Upload;

/**
 * Blog posts (module «blog»).
 *
 *   GET  /admin/posts/[?q=&page=]     the list: drafts first, then the newest
 *   GET  /admin/posts/edit/{id}/      the form (0 = a new post)
 *   POST /admin/posts/edit/{id}/      save
 *   POST /admin/posts/delete/{id}/
 */
class Posts extends Base {
    protected string $module = 'blog';
    protected string $section = 'posts';

    protected function get(string $q = '', int $page = 1)
    {
        $t = PostsTable::getInstance($this->context);
        $per = 25;
        $page = max(1, $page);
        $rows = [];
        foreach ($t->all($q, $per, ($page - 1) * $per) as $p) {
            $state = $p['published_at'] === null ? 'draft' : (strtotime($p['published_at']) > time() ? 'scheduled' : 'published');
            $rows[] = $p + ['state' => $state, 'date' => Present::dateTime($p['published_at'])];
        }
        return $this->page('posts', ['rows' => $rows, 'q' => $q,
            'pager' => \App\Controllers\Blog::pager($page, max(1, (int) ceil($t->countAll($q) / $per)), '/admin/posts/', ['q' => $q])], 'Posts');
    }
    protected function getEdit()
    {
        $id = $this->id();
        $p = $id ? PostsTable::getInstance($this->context)->get($id) : null;
        if ($id && !$p) {
            throw new \App\Exceptions\NotFound();
        }
        $v = $p ?: ['id' => 0, 'title' => '', 'slug' => '', 'excerpt' => '', 'body_md' => '', 'cover' => '', 'category_id' => '', 'meta_description' => '', 'published_at' => null];
        $v['published_input'] = $v['published_at'] ? date('Y-m-d\TH:i', strtotime($v['published_at'])) : '';
        $v['state'] = $p ? ($p['published_at'] === null ? 'draft' : 'published') : 'draft';
        return $this->form($v, []);
    }
    private function form(array $v, array $errors)
    {
        return $this->page('post-edit', ['v' => $v, 'errors' => $errors, 'categories' => Categories::getInstance($this->context)->options('blog')],
            $v['id'] ? 'Edit post' : 'New post');
    }
    protected function postEdit(string $title = '', string $slug = '', string $excerpt = '', string $body_md = '', int $category_id = 0,
        string $meta_description = '', string $state = 'draft', string $published_input = '', string $remove_cover = '')
    {
        $id = $this->id();
        $t = PostsTable::getInstance($this->context);
        $old = $id ? $t->get($id) : null;
        if ($id && !$old) {
            throw new \App\Exceptions\NotFound();
        }
        $title = trim($title);
        $errors = [];
        if ($title === '' || mb_strlen($title) > 200) {
            $errors['title'] = 'A title is needed (up to 200 characters).';
        }
        $publishedAt = null;
        if ($state === 'published') {
            $publishedAt = trim($published_input) !== '' && strtotime($published_input) ? date('Y-m-d H:i:s', strtotime($published_input)) : date('Y-m-d H:i:s');
        }
        [$cover, $err] = Upload::getInstance($this->context)->image($this->request->getFile('cover'), 'posts');
        if ($err !== '') {
            $errors['cover'] = $err;
        }
        $finalCover = $cover !== '' ? $cover : ($remove_cover !== '' ? '' : ($old['cover'] ?? ''));
        $v = ['id' => $id, 'title' => $title, 'slug' => $slug, 'excerpt' => trim($excerpt), 'body_md' => $body_md, 'cover' => $old['cover'] ?? '',
            'category_id' => $category_id, 'meta_description' => trim($meta_description), 'state' => $state, 'published_input' => $published_input];
        if ($errors) {
            if ($cover !== '') {
                Upload::getInstance($this->context)->delete($cover);
            }
            return $this->form($v, $errors);
        }
        if ($old && $old['cover'] !== $finalCover) {
            Upload::getInstance($this->context)->delete($old['cover']);
        }
        $saved = $t->save($id, ['slug' => $t->uniqueSlug('posts', trim($slug) !== '' ? $slug : $title, $id), 'title' => $title, 'excerpt' => mb_substr($v['excerpt'], 0, 400),
            'body_md' => $body_md, 'body_html' => Markdown::getInstance($this->context)->toHtml($body_md), 'cover' => $finalCover,
            'category_id' => $category_id ?: null, 'author_id' => (int) $this->context->user()['id'], 'meta_description' => mb_substr($v['meta_description'], 0, 300),
            'published_at' => $publishedAt]);
        $this->flash('The post is saved.');
        return new RedirectResponse('/admin/posts/edit/' . $saved . '/');
    }
    protected function postDelete()
    {
        $t = PostsTable::getInstance($this->context);
        $p = $t->get($this->id());
        if ($p) {
            Upload::getInstance($this->context)->delete($p['cover']);
            $t->delete((int) $p['id']);
            $this->flash('«' . $p['title'] . '» is deleted.');
        }
        return new RedirectResponse('/admin/posts/');
    }
}
