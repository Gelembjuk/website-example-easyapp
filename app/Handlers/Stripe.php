<?php

namespace App\Handlers;

/**
 * Card payments through Stripe Checkout, with Stripe's REST API over curl (no SDK to install).
 * STRIPE_SECRET: sk_test_… = test mode (nothing real moves), sk_live_… = real money.
 * STRIPE_WEBHOOK_SECRET: whsec_… of the endpoint https://<site>/stripe/webhook/.
 */
class Stripe extends Handler {
    public function enabled(): bool
    {
        return (string) $this->context->config->stripe_Secret !== '';
    }
    /** @return array the decoded answer; throws on an error answer */
    public function call(string $method, string $path, array $params = []): array
    {
        $ch = curl_init('https://api.stripe.com/v1/' . ltrim($path, '/') . ($method === 'GET' && $params ? '?' . http_build_query($params) : ''));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERPWD => $this->context->config->stripe_Secret . ':',
            CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20'],
        ]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $msg = is_array($data) ? ($data['error']['message'] ?? 'error') : ($err ?: 'no answer');
            throw new \Exception('Stripe ' . $method . ' ' . $path . ': ' . $code . ' ' . $msg);
        }
        return $data;
    }
    /** A Checkout Session for the order; returns Stripe's page to send the customer to. */
    public function checkout(array $order, string $token): string
    {
        $base = $this->context->config->absoluteBase();
        $params = [
            'mode' => 'payment',
            'customer_email' => $order['email'],
            'client_reference_id' => (string) $order['id'],
            'metadata' => ['order' => (string) $order['id']],
            'payment_intent_data' => ['description' => $this->context->config->site_Name . ' order ' . $order['number'], 'metadata' => ['order' => (string) $order['id']]],
            'success_url' => $base . '/checkout/paid/?o=' . $token . '&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $base . '/order/' . $token . '/',
            'expires_at' => time() + 23 * 3600,
            'line_items' => [],
        ];
        $currency = strtolower($order['currency']);
        foreach (\App\Database\Orders::getInstance($this->context)->items((int) $order['id']) as $i) {
            $params['line_items'][] = ['quantity' => (int) $i['qty'], 'price_data' => ['currency' => $currency, 'unit_amount' => (int) $i['unit_price'],
                'product_data' => ['name' => mb_substr($i['name'], 0, 250)]]];
        }
        if ((int) $order['shipping'] > 0) {
            $params['line_items'][] = ['quantity' => 1, 'price_data' => ['currency' => $currency, 'unit_amount' => (int) $order['shipping'],
                'product_data' => ['name' => 'Shipping']]];
        }
        $s = $this->call('POST', 'checkout/sessions', $params);
        \App\Database\Orders::getInstance($this->context)->setSession((int) $order['id'], (string) $s['id']);
        return (string) $s['url'];
    }
    /**
     * The webhook's Stripe-Signature header: "t=…,v1=…", an HMAC-SHA256 of "t.payload" with the
     * endpoint's secret, at most 5 minutes old. Returns the event, or null when it is not from Stripe.
     */
    public function event(string $payload, string $header): ?array
    {
        $secret = (string) $this->context->config->stripe_Webhook_Secret;
        if ($secret === '' || $header === '') {
            return null;
        }
        $t = 0;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $t = (int) $v;
            } elseif ($k === 'v1') {
                $sigs[] = $v;
            }
        }
        if (!$t || abs(time() - $t) > 300) {
            return null;
        }
        $want = hash_hmac('sha256', $t . '.' . $payload, $secret);
        foreach ($sigs as $s) {
            if (hash_equals($want, $s)) {
                $e = json_decode($payload, true);
                return is_array($e) ? $e : null;
            }
        }
        return null;
    }
}
