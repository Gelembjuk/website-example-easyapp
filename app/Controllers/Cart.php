<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Handlers\Cart as CartHandler;

/**
 * The cart (module «shop»). Kept in the session: only product ids and quantities.
 *
 *   GET  /cart/
 *   POST /cart/add/      product, qty, back
 *   POST /cart/update/   qty[product id] = n   (0 removes)
 *   POST /cart/remove/   product
 */
class Cart extends Base {
    protected string $module = 'shop';
    protected string $section = 'cart';

    protected function get()
    {
        $cart = CartHandler::getInstance($this->context)->contents();
        $present = $this->present();
        $config = $this->context->config;
        $free = (int) $config->shop_Free_Shipping_From;
        return $this->page('Cart/view', [
            'cart' => $cart, 'subtotal' => $present->money($cart['subtotal']), 'shipping' => $cart['shipping'] ? $present->money($cart['shipping']) : 'Free',
            'total' => $present->money($cart['total']),
            'free_note' => $free > 0 && $cart['subtotal'] > 0 && $cart['subtotal'] < $free ? 'Free shipping from ' . $present->money($free) . ': ' . $present->money($free - $cart['subtotal']) . ' to go.' : '',
            'csrf' => $this->csrf(), 'NOINDEX' => '1',
        ], 'Cart');
    }
    protected function postAdd(int $product = 0, int $qty = 1, string $back = '')
    {
        $this->flash(CartHandler::getInstance($this->context)->add($product, $qty));
        return $this->back($back, '/cart/');
    }
    protected function postUpdate(array $qty = [])
    {
        $cart = CartHandler::getInstance($this->context);
        foreach ($qty as $id => $n) {
            $cart->set((int) $id, (int) $n);
        }
        $this->flash('Cart updated.');
        return new RedirectResponse('/cart/');
    }
    protected function postRemove(int $product = 0)
    {
        CartHandler::getInstance($this->context)->remove($product);
        return new RedirectResponse('/cart/');
    }
}
