<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Orders;
use \App\Handlers\Stripe;

/**
 * An order's page, by the secret link from the email (module «shop»). Whoever has the link sees
 * the order: the token is 40 random hex characters and only its hash is stored.
 *
 *   GET  /order/{token}/   what was ordered, the status, the bank details or «Pay by card»
 *   POST /order/{token}/   pay by card again (an unpaid card order: Stripe's page was closed)
 */
class Order extends Base {
    protected string $module = 'shop';

    private function order(string $token): array
    {
        $o = Orders::getInstance($this->context)->byToken($token);
        if (!$o) {
            throw new \App\Exceptions\NotFound('There is no order at this address. Check the link in your email.');
        }
        return $o;
    }
    protected function get(string $token = '')
    {
        $o = $this->order($token);
        return $this->page('Order/view', self::view($this->context, $o) + [
            'token' => $token, 'csrf' => $this->csrf(), 'NOINDEX' => '1',
            'can_pay' => $o['status'] === 'pending' && $o['payment'] === 'card' && Stripe::getInstance($this->context)->enabled(),
            'bank' => $o['status'] === 'pending' && $o['payment'] === 'bank' ? $this->context->config->bankDetails() : '',
        ], 'Order ' . $o['number']);
    }
    protected function post(string $token = '')
    {
        $o = $this->order($token);
        if ($o['status'] !== 'pending' || $o['payment'] !== 'card') {
            return new RedirectResponse('/order/' . $token . '/');
        }
        try {
            return new RedirectResponse(Stripe::getInstance($this->context)->checkout($o, $token));
        } catch (\Exception $e) {
            $this->context->errorLogger->error('stripe checkout again: ' . $e->getMessage());
            $this->flash('The card payment page could not be opened. Please try again in a minute.');
            return new RedirectResponse('/order/' . $token . '/');
        }
    }
    /** An order with its lines, ready for a template (also used by /me/ and the admin panel). */
    public static function view(\App\Context $context, array $o): array
    {
        $present = \App\Handlers\Present::getInstance($context);
        $items = [];
        foreach (Orders::getInstance($context)->items((int) $o['id']) as $i) {
            $items[] = ['name' => $i['name'], 'sku' => $i['sku'], 'qty' => (int) $i['qty'], 'unit' => $present->money((int) $i['unit_price'], $o['currency']),
                'line' => $present->money((int) $i['line_total'], $o['currency']), 'product_id' => (int) $i['product_id']];
        }
        return ['order' => $o + [
            'status_label' => Orders::STATUSES[$o['status']], 'date' => \App\Handlers\Present::dateTime($o['created_at']),
            'subtotal_txt' => $present->money((int) $o['subtotal'], $o['currency']),
            'shipping_txt' => (int) $o['shipping'] ? $present->money((int) $o['shipping'], $o['currency']) : 'Free',
            'total_txt' => $present->money((int) $o['total'], $o['currency']),
            'country_name' => \App\Handlers\Countries::name($o['country']),
            'payment_label' => $o['payment'] === 'card' ? 'Card (Stripe)' : 'Bank transfer',
        ], 'items' => $items];
    }
}
