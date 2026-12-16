<?php

namespace App\Controllers;

use \App\Handlers\Auth;

/**
 *   GET  /register/?back=/path   the form
 *   POST /register/              name, email, password (+ back): signed in at once, a «confirm your email» letter goes out
 *   GET  /register/confirm/?t=…  the link from that letter
 */
class Register extends Base {
    protected function get(string $back = '')
    {
        if ($this->context->isSignedIn()) {
            return $this->back($back, '/me/');
        }
        return $this->page('Auth/register', ['error' => '', 'v' => ['name' => '', 'email' => ''], 'back' => $back, 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'Create an account');
    }
    protected function post(string $name = '', string $email = '', string $password = '', string $website = '', string $back = '')
    {
        if ($website !== '') {
            // The hidden field: only bots fill it.
            usleep(500000);
            return $this->back('/');
        }
        $error = Auth::getInstance($this->context)->register($email, $password, $name);
        if ($error === '') {
            $this->flash('Welcome! We sent a letter to ' . mb_strtolower(trim($email)) . ': please confirm the address.');
            return $this->back($back, '/me/');
        }
        return $this->page('Auth/register', ['error' => $error, 'v' => ['name' => $name, 'email' => $email], 'back' => $back, 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'Create an account');
    }
    protected function getConfirm(string $t = '')
    {
        $u = \App\Database\Users::getInstance($this->context)->confirm($t);
        $this->context->forgetUser();
        return $this->page('Auth/confirmed', ['ok' => (bool) $u, 'NOINDEX' => '1'], $u ? 'Email confirmed' : 'Link not valid');
    }
}
