<?php

namespace App\Handlers;

use \App\Database\Orders;
use \App\Database\Products;

/**
 * The shop's business rules: shipping, placing an order, payment, status changes and their
 * emails. Controllers (checkout, Stripe, the admin panel) and cli.php all go through here.
 *
 * Stock is taken when the order is placed (inside a transaction that locks the product rows, so
 * two customers can never buy the last piece twice) and given back when an order is cancelled.
 */
class Shop extends Handler {
    /** Which status may follow which (the admin panel offers only these). */
    public const NEXT = [
        'pending' => ['paid', 'cancelled'],
        'paid' => ['processing', 'shipped', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped' => ['completed'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function shipping(int $subtotal): int
    {
        $c = $this->context->config;
        $free = (int) $c->shop_Free_Shipping_From;
        if ($subtotal <= 0 || ($free > 0 && $subtotal >= $free)) {
            return 0;
        }
        return (int) $c->shop_Shipping_Flat_Rate;
    }
    /** bank | card => label, only those switched on. */
    public function paymentMethods(): array
    {
        $m = [];
        if ($this->context->config->shop_Bank_Transfer) {
            $m['bank'] = 'Bank transfer';
        }
        if (Stripe::getInstance($this->context)->enabled()) {
            $m['card'] = 'Card (Stripe)';
        }
        return $m;
    }
    /**
     * Checks the form and places the order from the cart.
     * Returns ['errors' => [field => message]] or ['order' => row, 'token' => secret link part].
     * $f: name, email, phone, address, city, postcode, country, note, payment.
     */
    public function placeOrder(array $f, ?array $user): array
    {
        $f = array_map(fn ($v) => trim((string) $v), $f);
        $errors = [];
        foreach (['name' => 'your name', 'address' => 'the street and house', 'city' => 'the city', 'postcode' => 'the postcode'] as $k => $what) {
            if ($f[$k] === '') {
                $errors[$k] = 'Please enter ' . $what . '.';
            }
        }
        if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please check the email address.';
        }
        if (!in_array($f['country'], $this->context->config->shippingCountries(), true)) {
            $errors['country'] = 'We do not deliver to this country.';
        }
        if (!isset($this->paymentMethods()[$f['payment']])) {
            $errors['payment'] = 'Please choose how to pay.';
        }
        foreach (['name' => 100, 'email' => 190, 'phone' => 40, 'address' => 255, 'city' => 100, 'postcode' => 20, 'note' => 1000] as $k => $max) {
            if (mb_strlen($f[$k]) > $max) {
                $errors[$k] = 'This is too long (up to ' . $max . ' characters).';
            }
        }
        $cart = Cart::getInstance($this->context)->raw();
        if (!$cart) {
            $errors['cart'] = 'Your cart is empty.';
        }
        if ($errors) {
            return ['errors' => $errors];
        }

        $products = Products::getInstance($this->context);
        $orders = Orders::getInstance($this->context);
        $products->begin();
        try {
            $locked = $products->lockByIds(array_keys($cart));
            $lines = [];
            $subtotal = 0;
            foreach ($cart as $id => $qty) {
                $p = $locked[$id] ?? null;
                if (!$p || $p['active'] !== 'y') {
                    throw new \DomainException('A product in your cart is no longer for sale. Please check the cart.');
                }
                if ($qty > (int) $p['stock']) {
                    throw new \DomainException((int) $p['stock'] > 0 ? 'Only ' . (int) $p['stock'] . ' of «' . $p['name'] . '» are left. Please check the cart.' : '«' . $p['name'] . '» has just sold out. Please check the cart.');
                }
                $lines[] = ['product_id' => (int) $id, 'name' => $p['name'], 'sku' => $p['sku'], 'unit_price' => (int) $p['price'], 'qty' => $qty];
                $subtotal += (int) $p['price'] * $qty;
            }
            $shipping = $this->shipping($subtotal);
            [$orderId, $token] = $orders->create($f + ['user_id' => $user ? (int) $user['id'] : null, 'subtotal' => $subtotal, 'shipping' => $shipping,
                'total' => $subtotal + $shipping, 'currency' => strtoupper((string) $this->context->config->shop_Currency)], $lines);
            foreach ($lines as $l) {
                $products->changeStock($l['product_id'], -$l['qty']);
            }
            $products->commit();
        } catch (\DomainException $e) {
            $products->rollback();
            return ['errors' => ['cart' => $e->getMessage()]];
        } catch (\Throwable $e) {
            $products->rollback();
            throw $e;
        }
        Cart::getInstance($this->context)->clear();
        $order = $orders->get($orderId);
        $this->emailPlaced($order, $token);
        return ['order' => $order, 'token' => $token];
    }
    /** Paid (Stripe's webhook, the Stripe return page, or the admin for a bank transfer). Emails the customer once. */
    public function markPaid(array $order, string $paymentRef): bool
    {
        if (!Orders::getInstance($this->context)->markPaid((int) $order['id'], $paymentRef)) {
            return false;
        }
        $order = Orders::getInstance($this->context)->get((int) $order['id']);
        $m = Mailer::getInstance($this->context);
        $m->notify($order['email'], 'Payment received for order ' . $order['number'], $m->layout('Thank you, we have your payment',
            ['Order ' . $order['number'] . ' is paid: ' . Present::getInstance($this->context)->money((int) $order['total'], $order['currency']) . '.', 'We will let you know when it ships.']));
        $m->toOwner('Order ' . $order['number'] . ' is paid', $m->layout('Order ' . $order['number'] . ' is paid',
            [$order['name'] . ' · ' . Present::getInstance($this->context)->money((int) $order['total'], $order['currency'])], 'Open the order', $m->url('/admin/orders/view/' . $order['id'] . '/')));
        return true;
    }
    /** A status change from the admin panel (or cli/Stripe). Gives the stock back on cancel; emails on shipped. '' or the error. */
    public function changeStatus(array $order, string $to): string
    {
        $from = $order['status'];
        if (!in_array($to, self::NEXT[$from] ?? [], true)) {
            return 'An order that is «' . Orders::STATUSES[$from] . '» cannot become «' . (Orders::STATUSES[$to] ?? $to) . '».';
        }
        if ($to === 'paid') {
            return $this->markPaid($order, 'manual') ? '' : 'The order has changed meanwhile; reload the page.';
        }
        $orders = Orders::getInstance($this->context);
        $products = Products::getInstance($this->context);
        $products->begin();
        if (!$orders->setStatus((int) $order['id'], $from, $to)) {
            $products->rollback();
            return 'The order has changed meanwhile; reload the page.';
        }
        if ($to === 'cancelled') {
            foreach ($orders->items((int) $order['id']) as $i) {
                if ($i['product_id']) {
                    $products->changeStock((int) $i['product_id'], (int) $i['qty']);
                }
            }
        }
        $products->commit();
        $m = Mailer::getInstance($this->context);
        if ($to === 'shipped') {
            $m->notify($order['email'], 'Order ' . $order['number'] . ' is on its way', $m->layout('Your order is on its way',
                ['Order ' . $order['number'] . ' has been shipped to ' . $order['address'] . ', ' . $order['city'] . '.']));
        } elseif ($to === 'cancelled') {
            $m->notify($order['email'], 'Order ' . $order['number'] . ' is cancelled', $m->layout('Your order is cancelled',
                ['Order ' . $order['number'] . ' has been cancelled.', $order['status'] === 'pending' ? 'Nothing was charged.' : 'If you paid, the money will be returned to you.']));
        }
        return '';
    }
    /** Card orders left unpaid for a day: cancelled, their stock goes back (cli.php cleanup; Stripe's own "expired" event does it sooner). */
    public function cancelStale(): int
    {
        $n = 0;
        foreach (Orders::getInstance($this->context)->staleCardOrders(24) as $o) {
            if ($this->changeStatus($o, 'cancelled') === '') {
                $n++;
            }
        }
        return $n;
    }
    /** Lines as [label, value] pairs for emails. */
    public function emailRows(array $order): array
    {
        $present = Present::getInstance($this->context);
        $rows = [];
        foreach (Orders::getInstance($this->context)->items((int) $order['id']) as $i) {
            $rows[] = [$i['qty'] . ' × ' . $i['name'], $present->money((int) $i['line_total'], $order['currency'])];
        }
        $rows[] = ['Shipping', (int) $order['shipping'] ? $present->money((int) $order['shipping'], $order['currency']) : 'Free'];
        $rows[] = ['Total', $present->money((int) $order['total'], $order['currency'])];
        return $rows;
    }
    private function emailPlaced(array $order, string $token): void
    {
        $m = Mailer::getInstance($this->context);
        $money = Present::getInstance($this->context)->money((int) $order['total'], $order['currency']);
        $intro = ['Thank you, ' . $order['name'] . '! We have your order ' . $order['number'] . '.'];
        if ($order['payment'] === 'bank') {
            $intro[] = 'Please transfer ' . $money . ' with the reference «' . $order['number'] . '» to:';
            $intro[] = $this->context->config->bankDetails();
            $intro[] = 'We send the order as soon as the money arrives.';
        }
        $m->notify($order['email'], 'Order ' . $order['number'] . ' received', $m->layout('Order ' . $order['number'] . ' received', $intro,
            'See your order', $m->url('/order/' . $token . '/'), $this->emailRows($order)));
        $m->toOwner('New order ' . $order['number'] . ' · ' . $money, $m->layout('New order ' . $order['number'],
            [$order['name'] . ' <' . $order['email'] . '>', ($order['payment'] === 'bank' ? 'Bank transfer: mark it paid when the money arrives.' : 'Card payment through Stripe.')],
            'Open the order', $m->url('/admin/orders/view/' . $order['id'] . '/'), $this->emailRows($order)), $order['email']);
    }
}
