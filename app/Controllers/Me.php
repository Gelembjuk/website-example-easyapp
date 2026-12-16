<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Orders;
use \App\Database\Users;
use \App\Handlers\Auth;

/**
 * My account: my orders, my name and password.
 *
 *   GET  /me/
 *   GET  /me/order/{id}/      one of my orders
 *   POST /me/name/            name
 *   POST /me/password/        current, password
 *   POST /me/confirm/         the «confirm your email» letter again
 */
class Me extends Signed {
    protected string $section = 'me';

    protected function get()
    {
        $u = $this->context->user();
        $present = $this->present();
        $orders = [];
        if ($this->context->config->module('shop')) {
            foreach (Orders::getInstance($this->context)->ofUser($this->userId()) as $o) {
                $orders[] = ['id' => (int) $o['id'], 'number' => $o['number'], 'date' => \App\Handlers\Present::date($o['created_at']),
                    'status' => $o['status'], 'status_label' => Orders::STATUSES[$o['status']], 'pieces' => (int) $o['pieces'],
                    'total' => $present->money((int) $o['total'], $o['currency'])];
            }
        }
        return $this->page('Me/home', ['u' => $u, 'orders' => $orders, 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'My account');
    }
    protected function getOrder(int $id = 0)
    {
        $o = Orders::getInstance($this->context)->get($id);
        if (!$o || (int) $o['user_id'] !== $this->userId()) {
            throw new \App\Exceptions\NotFound();
        }
        return $this->page('Order/view', Order::view($this->context, $o) + ['token' => '', 'csrf' => '', 'can_pay' => false,
            'bank' => $o['status'] === 'pending' && $o['payment'] === 'bank' ? $this->context->config->bankDetails() : '', 'mine' => true, 'NOINDEX' => '1'],
            'Order ' . $o['number']);
    }
    protected function postName(string $name = '')
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            $this->flash('Please enter a name (up to 100 characters).');
        } else {
            Users::getInstance($this->context)->setName($this->userId(), $name);
            $this->flash('Your name is saved.');
        }
        return new RedirectResponse('/me/');
    }
    protected function postPassword(string $current = '', string $password = '')
    {
        $u = $this->context->user();
        if (!password_verify($current, $u['password_hash'])) {
            $this->flash('The current password is not right.');
        } elseif (mb_strlen($password) < Auth::MIN_PASSWORD) {
            $this->flash('The new password needs at least ' . Auth::MIN_PASSWORD . ' characters.');
        } else {
            Users::getInstance($this->context)->setPassword($this->userId(), $password);
            $this->flash('Your password is changed.');
        }
        return new RedirectResponse('/me/');
    }
    protected function postConfirm()
    {
        $sent = Auth::getInstance($this->context)->sendConfirm($this->userId());
        $this->flash($sent ? 'We sent the letter again. Check your inbox (and the spam folder).' : 'Your email is already confirmed.');
        return new RedirectResponse('/me/');
    }
}
