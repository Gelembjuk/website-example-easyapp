<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Handlers\Auth;
use \App\Database\Users;

/**
 *   GET  /login/?back=/path   the form
 *   POST /login/              email + password (+ back)
 *   POST /login/out/          sign out
 *   GET  /login/forgot/       «forgot password»: email → a letter with a link (2 hours)
 *   POST /login/forgot/
 *   GET  /login/reset/?t=…    the new password form
 *   POST /login/reset/        t + password → signed in
 */
class Login extends Base {
    protected function get(string $back = '')
    {
        if ($this->context->isSignedIn()) {
            return $this->back($back, '/me/');
        }
        return $this->page('Auth/login', ['error' => '', 'email' => '', 'back' => $back, 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'Sign in');
    }
    protected function post(string $email = '', string $password = '', string $back = '')
    {
        $error = Auth::getInstance($this->context)->attempt($email, $password);
        if ($error === '') {
            return $this->back($back, $this->context->isAdmin() ? '/admin/' : '/me/');
        }
        return $this->page('Auth/login', ['error' => $error, 'email' => $email, 'back' => $back, 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'Sign in');
    }
    protected function postOut()
    {
        Auth::getInstance($this->context)->signOut();
        return new RedirectResponse('/');
    }
    protected function getForgot()
    {
        return $this->page('Auth/forgot', ['sent' => false, 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'Forgot password');
    }
    protected function postForgot(string $email = '')
    {
        Auth::getInstance($this->context)->sendReset($email);
        // The same answer whether the address has an account or not.
        return $this->page('Auth/forgot', ['sent' => true, 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'Forgot password');
    }
    protected function getReset(string $t = '')
    {
        $ok = Users::getInstance($this->context)->byResetToken($t) !== null;
        return $this->page('Auth/reset', ['ok' => $ok, 't' => $t, 'error' => '', 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'New password');
    }
    protected function postReset(string $t = '', string $password = '')
    {
        $users = Users::getInstance($this->context);
        $u = $users->byResetToken($t);
        if (!$u) {
            return $this->page('Auth/reset', ['ok' => false, 't' => '', 'error' => '', 'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'New password');
        }
        if (mb_strlen($password) < Auth::MIN_PASSWORD) {
            return $this->page('Auth/reset', ['ok' => true, 't' => $t, 'error' => 'The password needs at least ' . Auth::MIN_PASSWORD . ' characters.',
                'csrf' => $this->csrf(), 'NOINDEX' => '1'], 'New password');
        }
        $users->finishReset((int) $u['id'], $password);
        $users->markConfirmed((int) $u['id']);
        Auth::getInstance($this->context)->signInAs((int) $u['id']);
        $this->flash('Your password is changed.');
        return new RedirectResponse('/me/');
    }
}
