<?php

namespace App\Handlers;

use \App\Database\Products;

/**
 * The cart lives in the session as product id => quantity, nothing else. Prices, names and stock
 * are always read from the database again, so nothing the browser sends can change a price.
 */
class Cart extends Handler {
    public const MAX_QTY = 20;

    /** @return array<int,int> */
    public function raw(): array
    {
        $cart = $this->context->session->get('cart');
        return is_array($cart) ? array_map('intval', $cart) : [];
    }
    private function store(array $cart): void
    {
        $this->context->session->set('cart', array_filter($cart, fn ($q) => $q > 0));
    }
    public function count(): int
    {
        return array_sum($this->raw());
    }
    /** Adds $qty pieces; returns the message for the visitor. */
    public function add(int $productId, int $qty): string
    {
        $p = Products::getInstance($this->context)->get($productId);
        if (!$p || $p['active'] !== 'y') {
            throw new \App\Exceptions\NotFound('This product is not for sale.');
        }
        $cart = $this->raw();
        $want = min(self::MAX_QTY, max(1, $qty) + ($cart[$productId] ?? 0));
        $cart[$productId] = min($want, max(0, (int) $p['stock']));
        $this->store($cart);
        if ($cart[$productId] === 0) {
            return '«' . $p['name'] . '» is sold out.';
        }
        return $cart[$productId] < $want ? 'Only ' . $cart[$productId] . ' of «' . $p['name'] . '» are available; they are in your cart.' : '«' . $p['name'] . '» is in your cart.';
    }
    public function set(int $productId, int $qty): void
    {
        $cart = $this->raw();
        if (isset($cart[$productId])) {
            $cart[$productId] = min(self::MAX_QTY, max(0, $qty));
            $this->store($cart);
        }
    }
    public function remove(int $productId): void
    {
        $cart = $this->raw();
        unset($cart[$productId]);
        $this->store($cart);
    }
    public function clear(): void
    {
        $this->context->session->delete('cart');
    }
    /**
     * The cart as it stands now: lines with today's prices, the totals, and what is wrong (a product
     * gone or fewer in stock than wanted). ['lines' => [...], 'subtotal', 'shipping', 'total', 'problems' => [...]]
     */
    public function contents(): array
    {
        $cart = $this->raw();
        $products = $cart ? Products::getInstance($this->context)->byIds(array_keys($cart)) : [];
        $present = Present::getInstance($this->context);
        $lines = [];
        $problems = [];
        $subtotal = 0;
        foreach ($cart as $id => $qty) {
            $p = $products[$id] ?? null;
            if (!$p || $p['active'] !== 'y') {
                $problems[] = 'A product in your cart is no longer for sale and was taken out.';
                $this->remove($id);
                continue;
            }
            if ($qty > (int) $p['stock']) {
                $problems[] = (int) $p['stock'] > 0 ? 'Only ' . (int) $p['stock'] . ' of «' . $p['name'] . '» are left.' : '«' . $p['name'] . '» is sold out.';
            }
            $line = (int) $p['price'] * $qty;
            $subtotal += $line;
            $lines[] = ['product' => $present->product($p), 'qty' => $qty, 'line' => $present->money($line), 'unit' => (int) $p['price'], 'max' => min(self::MAX_QTY, max(1, (int) $p['stock']))];
        }
        $shipping = Shop::getInstance($this->context)->shipping($subtotal);
        return ['lines' => $lines, 'subtotal' => $subtotal, 'shipping' => $shipping, 'total' => $subtotal + $shipping, 'problems' => array_values(array_unique($problems))];
    }
}
