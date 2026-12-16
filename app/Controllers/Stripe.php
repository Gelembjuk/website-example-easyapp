<?php

namespace App\Controllers;

use \App\Database\Orders;
use \App\Handlers\Shop;

/**
 * POST /stripe/webhook/ — Stripe tells the site about payments. No CSRF here: the Stripe-Signature
 * header proves the call is Stripe's (Handlers\Stripe::event). Set the endpoint up in Stripe's
 * dashboard for checkout.session.completed, checkout.session.async_payment_succeeded and
 * checkout.session.expired.
 *
 * Paid → the order is marked paid (once, even if the return page did it first).
 * Expired → an unpaid card order is cancelled and its stock goes back.
 */
class Stripe extends Base {
    protected string $module = 'shop';

    protected function beforePostAction()
    {
    }
    protected function postWebhook()
    {
        $e = \App\Handlers\Stripe::getInstance($this->context)->event((string) file_get_contents('php://input'), (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''));
        if (!$e) {
            throw new \App\Exceptions\BadRequest('bad signature');
        }
        $type = (string) ($e['type'] ?? '');
        $s = $e['data']['object'] ?? [];
        $order = Orders::getInstance($this->context)->bySession((string) ($s['id'] ?? ''));
        if (!$order) {
            return $this->raw('ignored', 'text/plain');
        }
        $shop = Shop::getInstance($this->context);
        if (($type === 'checkout.session.completed' && ($s['payment_status'] ?? '') === 'paid') || $type === 'checkout.session.async_payment_succeeded') {
            $shop->markPaid($order, (string) ($s['payment_intent'] ?? $s['id']));
        } elseif (in_array($type, ['checkout.session.expired', 'checkout.session.async_payment_failed'], true) && $order['status'] === 'pending') {
            $shop->changeStatus($order, 'cancelled');
        }
        return $this->raw('ok', 'text/plain');
    }
}
