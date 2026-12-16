<?php

namespace App\Handlers;

/** Small things the templates show the same way everywhere: money, dates, slugs, short texts. */
class Present extends Handler {
    private const SYMBOLS = ['EUR' => '€', 'GBP' => '£', 'USD' => '$', 'UAH' => '₴', 'PLN' => 'zł', 'CZK' => 'Kč', 'CHF' => 'CHF'];

    /** 2400 → "€24.00" (cents in, text out). The currency defaults to the shop's. */
    public function money(int $cents, string $currency = ''): string
    {
        $currency = strtoupper($currency ?: (string) $this->context->config->shop_Currency);
        $sym = self::SYMBOLS[$currency] ?? $currency . ' ';
        $amount = number_format($cents / 100, 2, '.', ',');
        return in_array($currency, ['PLN', 'CZK', 'UAH', 'CHF'], true) ? $amount . ' ' . trim($sym) : $sym . $amount;
    }
    /** "12 March 2026" */
    public static function date(?string $dt): string
    {
        return $dt ? date('j F Y', strtotime($dt)) : '';
    }
    /** "12 Mar 2026, 14:05" */
    public static function dateTime(?string $dt): string
    {
        return $dt ? date('j M Y, H:i', strtotime($dt)) : '';
    }
    /** "Morning Mug — 400 ml!" → "morning-mug-400-ml" (Latin letters, digits, hyphens). */
    public static function slug(string $s): string
    {
        $s = mb_strtolower(trim($s));
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            if ($t !== false && $t !== '') {
                $s = $t;
            }
        }
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        return substr(trim((string) $s, '-'), 0, 80);
    }
    /** The first $len characters of a text without Markdown, for excerpts and meta descriptions. */
    /** Plain text from the rendered HTML of a post or page: for excerpts and meta descriptions. */
    public static function plain(string $html, int $len = 160): string
    {
        $t = preg_replace(['~</h[1-6]>~i', '~<(br|/p|/li|/blockquote|/pre)\b[^>]*>~i'], ['. ', ' '], $html);
        $t = html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = trim((string) preg_replace(['/\s+/', '/([.:!?])\.(\s|$)/'], [' ', '$1$2'], $t));
        return mb_strlen($t) > $len ? rtrim(mb_substr($t, 0, $len - 1)) . '…' : $t;
    }
    /** A product row as the cards and pages show it. */
    public function product(array $p): array
    {
        return [
            'id' => (int) $p['id'], 'slug' => $p['slug'], 'name' => $p['name'], 'sku' => $p['sku'], 'summary' => $p['summary'],
            'price' => $this->money((int) $p['price']),
            'compare' => $p['compare_price'] && (int) $p['compare_price'] > (int) $p['price'] ? $this->money((int) $p['compare_price']) : '',
            'stock' => (int) $p['stock'], 'image' => $p['image'] !== '' ? '/' . ltrim($p['image'], '/') : '',
            'category' => $p['category_name'] ?? '', 'category_slug' => $p['category_slug'] ?? '',
            'initial' => mb_strtoupper(mb_substr($p['name'], 0, 1)),
        ];
    }
    /** A post row as the lists and the post page show it. */
    public function post(array $p): array
    {
        return [
            'id' => (int) $p['id'], 'slug' => $p['slug'], 'title' => $p['title'],
            'excerpt' => $p['excerpt'] !== '' ? $p['excerpt'] : self::plain($p['body_html'], 200),
            'cover' => $p['cover'] !== '' ? '/' . ltrim($p['cover'], '/') : '',
            'date' => self::date($p['published_at']), 'iso' => $p['published_at'] ? date('c', strtotime($p['published_at'])) : '',
            'category' => $p['category_name'] ?? '', 'category_slug' => $p['category_slug'] ?? '', 'author' => $p['author_name'] ?? '',
        ];
    }
}
