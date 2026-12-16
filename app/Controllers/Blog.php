<?php

namespace App\Controllers;

use \App\Database\Categories;
use \App\Database\Posts;
use \App\Handlers\Present;

/**
 * The blog (module «blog»).
 *
 *   GET /blog/[?page=2]                 the newest posts
 *   GET /blog/category/{slug}/[?page=]  one category
 *   GET /blog/{slug}/                   a post (admins also see drafts and scheduled posts, marked)
 *   GET /blog/feed/                     RSS
 */
class Blog extends Base {
    protected string $module = 'blog';
    protected string $section = 'blog';
    public const PER_PAGE = 9;

    protected function get(int $page = 1)
    {
        return $this->list(null, $page);
    }
    protected function getCategory(string $id = '', int $page = 1)
    {
        $cat = Categories::getInstance($this->context)->bySlug('blog', $id);
        if (!$cat) {
            throw new \App\Exceptions\NotFound();
        }
        return $this->list($cat, $page);
    }
    private function list(?array $cat, int $page)
    {
        $posts = Posts::getInstance($this->context);
        $catId = $cat ? (int) $cat['id'] : 0;
        $total = $posts->countPublished($catId);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, $page);
        if ($page > $pages) {
            throw new \App\Exceptions\NotFound();
        }
        $base = $cat ? '/blog/category/' . $cat['slug'] . '/' : '/blog/';
        return $this->page('Blog/index', [
            'posts' => array_map([$this->present(), 'post'], $posts->published($catId, self::PER_PAGE, ($page - 1) * self::PER_PAGE)),
            'category' => $cat, 'categories' => Categories::getInstance($this->context)->all('blog'),
            'pager' => self::pager($page, $pages, $base, []),
        ], ($cat ? $cat['name'] . ' · ' : '') . 'Blog' . ($page > 1 ? ' · page ' . $page : ''), $cat && $cat['description'] !== '' ? $cat['description'] : '');
    }
    protected function getPost(string $slug = '')
    {
        $admin = $this->context->isAdmin();
        $p = Posts::getInstance($this->context)->bySlug($slug, $admin);
        if (!$p) {
            throw new \App\Exceptions\NotFound();
        }
        $post = $this->present()->post($p);
        $state = $p['published_at'] === null ? 'draft' : (strtotime($p['published_at']) > time() ? 'scheduled' : '');
        $config = $this->context->config;
        $jsonld = json_encode(['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $p['title'],
            'datePublished' => $post['iso'], 'dateModified' => date('c', strtotime($p['updated_at'])),
            'author' => ['@type' => 'Person', 'name' => $p['author_name'] ?: $config->site_Name],
            'image' => $post['cover'] !== '' ? $config->absoluteBase() . $post['cover'] : null,
            'mainEntityOfPage' => $config->absoluteBase() . '/blog/' . $p['slug'] . '/'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        return $this->page('Blog/post', ['post' => $post, 'html' => $p['body_html'], 'state' => $state, 'edit' => $admin ? '/admin/posts/edit/' . $p['id'] . '/' : '',
            'JSONLD' => $jsonld, 'OG_TYPE' => 'article', 'OG_IMAGE' => $post['cover'] !== '' ? $config->absoluteBase() . $post['cover'] : '', 'NOINDEX' => $state !== '' ? '1' : ''],
            $p['title'], $p['meta_description'] !== '' ? $p['meta_description'] : $post['excerpt']);
    }
    protected function getFeed()
    {
        $config = $this->context->config;
        $base = $config->absoluteBase();
        $x = fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
            . '<title>' . $x($config->site_Name) . '</title><link>' . $x($base . '/blog/') . '</link><description>' . $x($config->site_Description) . '</description>'
            . '<atom:link href="' . $x($base . '/blog/feed/') . '" rel="self" type="application/rss+xml"/>';
        foreach (Posts::getInstance($this->context)->published(0, 20, 0) as $p) {
            $url = $base . '/blog/' . $p['slug'] . '/';
            $xml .= '<item><title>' . $x($p['title']) . '</title><link>' . $x($url) . '</link><guid>' . $x($url) . '</guid>'
                . '<pubDate>' . date(DATE_RSS, strtotime($p['published_at'])) . '</pubDate>'
                . '<description>' . $x($p['excerpt'] !== '' ? $p['excerpt'] : Present::plain($p['body_html'], 300)) . '</description></item>';
        }
        return $this->raw($xml . '</channel></rss>', 'application/rss+xml; charset=utf-8');
    }
    /** Page links for a list: [['n' => 1, 'url' => …, 'on' => bool], …] plus prev/next; [] for one page. */
    public static function pager(int $page, int $pages, string $base, array $query): array
    {
        if ($pages <= 1) {
            return [];
        }
        $url = fn (int $n) => $base . (($q = http_build_query(array_filter($query + ['page' => $n > 1 ? $n : null], fn ($v) => $v !== null && $v !== ''))) !== '' ? '?' . $q : '');
        $links = [];
        for ($n = 1; $n <= $pages; $n++) {
            if ($n === 1 || $n === $pages || abs($n - $page) <= 2) {
                $links[] = ['n' => $n, 'url' => $url($n), 'on' => $n === $page];
            } elseif (end($links)['n'] !== 0) {
                $links[] = ['n' => 0, 'url' => '', 'on' => false];
            }
        }
        return ['links' => $links, 'prev' => $page > 1 ? $url($page - 1) : '', 'next' => $page < $pages ? $url($page + 1) : ''];
    }
}
