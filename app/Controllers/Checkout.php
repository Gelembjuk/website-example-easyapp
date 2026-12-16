<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Orders;
use \App\Handlers\Cart as CartHandler;
use \App\Handlers\Shop;
use \App\Handlers\Stripe;

/**
 * The checkout (module «shop»). Guests can buy; a signed-in customer gets the form filled in
 * and the order in /me/.
 *
 *   GET  /checkout/                          the form
 *   POST /checkout/                          places the order (Handlers\Shop::placeOrder), then:
 *                                            bank transfer → the order's page with the bank details;
 *                                            card → Stripe's payment page
 *   GET  /checkout/paid/?o={token}&session_id=…   back from Stripe: asks Stripe, marks the order paid
 */
class Checkout extends Base {
    protected string $module = 'shop';
    protected string $section = 'cart';

    protected function get()
    {
        $u = $this->context->user();
        return $this->form(['name' => $u['name'] ?? '', 'email' => $u['email'] ?? '', 'phone' => '', 'address' => '', 'city' => '',
            'postcode' => '', 'country' => '', 'note' => '', 'payment' => ''], []);
    }
    private function form(array $v, array $errors)
    {
        $cart = CartHandler::getInstance($this->context)->contents();
        if (!$cart['lines']) {
            $this->flash('Your cart is empty.');
            return new RedirectResponse('/cart/');
        }
        $present = $this->present();
        $methods = Shop::getInstance($this->context)->paymentMethods();
        if ($v['payment'] === '' && count($methods) > 0) {
            $v['payment'] = (string) array_key_first($methods);
        }
        return $this->page('Checkout/form', [
            'v' => $v, 'errors' => $errors, 'cart' => $cart, 'methods' => $methods,
            'countries' => \App\Handlers\Countries::names($this->context->config->shippingCountries()),
            'subtotal' => $present->money($cart['subtotal']), 'shipping' => $cart['shipping'] ? $present->money($cart['shipping']) : 'Free',
            'total' => $present->money($cart['total']), 'csrf' => $this->csrf(), 'NOINDEX' => '1',
        ], 'Checkout');
    }
    protected function post(string $name = '', string $email = '', string $phone = '', string $address = '', string $city = '',
        string $postcode = '', string $country = '', string $note = '', string $payment = '')
    {
        $v = compact('name', 'email', 'phone', 'address', 'city', 'postcode', 'country', 'note', 'payment');
        $result = Shop::getInstance($this->context)->placeOrder($v, $this->context->user());
        if (isset($result['errors'])) {
            if (isset($result['errors']['cart']) && count($result['errors']) === 1 && !CartHandler::getInstance($this->context)->raw()) {
                $this->flash($result['errors']['cart']);
                return new RedirectResponse('/cart/');
            }
            return $this->form($v, $result['errors']);
        }
        $order = $result['order'];
        $token = $result['token'];
        if ($order['payment'] === 'card') {
            try {
                return new RedirectResponse(Stripe::getInstance($this->context)->checkout($order, $token));
            } catch (\Exception $e) {
                $this->context->errorLogger->error('stripe checkout: ' . $e->getMessage());
                $this->flash('The card payment page could not be opened. Your order is saved: try paying again from this page in a minute.');
            }
        }
        return new RedirectResponse('/order/' . $token . '/');
    }
    /** Stripe sends the customer back here. The webhook does the same work; whichever comes first marks the order paid. */
    protected function getPaid(string $o = '', string $session_id = '')
    {
        $order = Orders::getInstance($this->context)->byToken($o);
        if (!$order) {
            throw new \App\Exceptions\NotFound();
        }
        if ($order['status'] === 'pending' && $order['stripe_session'] !== '' && hash_equals($order['stripe_session'], $session_id)) {
            try {
                $s = Stripe::getInstance($this->context)->call('GET', 'checkout/sessions/' . rawurlencode($order['stripe_session']));
                if (($s['payment_status'] ?? '') === 'paid') {
                    Shop::getInstance($this->context)->markPaid($order, (string) ($s['payment_intent'] ?? $s['id']));
                }
            } catch (\Exception $e) {
                $this->context->errorLogger->error('stripe return: ' . $e->getMessage());
            }
        }
        return new RedirectResponse('/order/' . $o . '/');
    }
}
