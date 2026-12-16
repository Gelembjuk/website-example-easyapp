<?php

namespace App\Controllers;

use \App\Database\Posts;
use \App\Database\Products;

/** GET / — the home page: the studio in one line, featured products, the newest posts. */
class Root extends Base {
    protected string $section = 'home';

    protected function get()
    {
        $config = $this->context->config;
        $present = $this->present();
        $products = $config->module('shop') ? array_map([$present, 'product'], Products::getInstance($this->context)->featured(4)) : [];
        $posts = $config->module('blog') ? array_map([$present, 'post'], Posts::getInstance($this->context)->published(0, 3, 0)) : [];
        $jsonld = json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $config->site_Name,
            'url' => $config->absoluteBase() . '/', 'description' => $config->site_Description], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        return $this->page('Root/home', ['products' => $products, 'posts' => $posts, 'JSONLD' => $jsonld]);
    }
}
