<?php

namespace App\Controllers;

use \App\Database\Categories;
use \App\Database\Pages;
use \App\Database\Posts;
use \App\Database\Products;

/**
 *   GET /sitemap.xml   every public address: home, pages, and (when their module is on) posts,
 *                      blog categories, products, shop categories, the contact form
 *   GET /robots.txt    allows everything but the private parts, and names the sitemap
 *
 * A new kind of public page adds its addresses to sitemap() here.
 */
class Seo extends Base {
    protected function getSitemap()
    {
        $config = $this->context->config;
        $base = $config->absoluteBase();
        $urls = [['/', null]];
        foreach (Pages::getInstance($this->context)->published() as $p) {
            $urls[] = ['/' . $p['slug'] . '/', $p['updated_at']];
        }
        if ($config->module('blog')) {
            $urls[] = ['/blog/', null];
            foreach (Categories::getInstance($this->context)->all('blog') as $c) {
                $urls[] = ['/blog/category/' . $c['slug'] . '/', null];
            }
            foreach (Posts::getInstance($this->context)->published(0, 5000, 0) as $p) {
                $urls[] = ['/blog/' . $p['slug'] . '/', $p['updated_at']];
            }
        }
        if ($config->module('shop')) {
            $urls[] = ['/shop/', null];
            foreach (Categories::getInstance($this->context)->all('shop') as $c) {
                $urls[] = ['/shop/category/' . $c['slug'] . '/', null];
            }
            foreach (Products::getInstance($this->context)->onSale([], 5000, 0) as $p) {
                $urls[] = ['/shop/' . $p['slug'] . '/', $p['updated_at']];
            }
        }
        if ($config->module('contact')) {
            $urls[] = ['/contact/', null];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$path, $modified]) {
            $xml .= '<url><loc>' . htmlspecialchars($base . $path, ENT_XML1) . '</loc>' . ($modified ? '<lastmod>' . date('Y-m-d', strtotime($modified)) . '</lastmod>' : '') . "</url>\n";
        }
        return $this->raw($xml . '</urlset>' . "\n", 'application/xml; charset=utf-8');
    }
    protected function getRobots()
    {
        $lines = ['User-agent: *', 'Disallow: /admin/', 'Disallow: /cart/', 'Disallow: /checkout/', 'Disallow: /order/', 'Disallow: /me/',
            'Disallow: /login/', 'Disallow: /register/', '', 'Sitemap: ' . $this->context->config->absoluteBase() . '/sitemap.xml'];
        return $this->raw(implode("\n", $lines) . "\n", 'text/plain; charset=utf-8');
    }
}
