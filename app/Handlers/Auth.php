<?php

namespace App\Handlers;

use \App\Database\Users;

/**
 * Accounts: email + password. After registering, a letter asks to confirm the email (the account
 * works meanwhile). Five wrong passwords in a row lock that account for 15 minutes.
 * Every method returns '' on success or the message for the form.
 */
class Auth extends Handler {
    public const MIN_PASSWORD = 8;

    public function register(string $email, string $password, string $name): string
    {
        $email = mb_strtolower(trim($email));
        $name = trim($name);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            return 'Please check the email address.';
        }
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            return 'The password needs at least ' . self::MIN_PASSWORD . ' characters.';
        }
        if ($name === '' || mb_strlen($name) > 100) {
            return 'Please tell us your name (up to 100 characters).';
        }
        $users = Users::getInstance($this->context);
        if ($users->byEmail($email)) {
            return 'This email already has an account. Sign in instead.';
        }
        $id = $users->create($email, $password, $name);
        $this->signInAs($id);
        $this->sendConfirm($id);
        return '';
    }
    /** The «confirm your email» letter (again). False when there is nothing to confirm or it could not be sent. */
    public function sendConfirm(int $id): bool
    {
        $users = Users::getInstance($this->context);
        $u = $users->get($id);
        if (!$u || $u['email_confirmed_at'] !== null) {
            return false;
        }
        $token = $users->startConfirm($id);
        $m = Mailer::getInstance($this->context);
        return $m->notify($u['email'], 'Confirm your email', $m->layout('Confirm your email',
            ['Hello ' . $u['name'] . ', please confirm that this address is yours.', 'If you did not create an account, simply ignore this email.'],
            'Confirm email', $m->url('/register/confirm/?t=' . $token)));
    }
    public function attempt(string $email, string $password): string
    {
        $users = Users::getInstance($this->context);
        $u = $users->byEmail($email);
        if (!$u) {
            usleep(300000);
            return 'Wrong email or password.';
        }
        if ($u['login_locked_until'] !== null && strtotime($u['login_locked_until']) > time()) {
            return 'Too many attempts. Try again in ' . (int) ceil((strtotime($u['login_locked_until']) - time()) / 60) . ' min.';
        }
        if ($u['blocked'] === 'y') {
            return 'This account is blocked.';
        }
        if (!password_verify($password, $u['password_hash'])) {
            $users->loginFailed((int) $u['id']);
            usleep(300000);
            return 'Wrong email or password.';
        }
        $this->signInAs((int) $u['id']);
        return '';
    }
    /** The «set a new password» letter. Says nothing about whether the address has an account. */
    public function sendReset(string $email): void
    {
        $users = Users::getInstance($this->context);
        $u = $users->byEmail($email);
        if (!$u || $u['blocked'] === 'y') {
            usleep(300000);
            return;
        }
        $token = $users->startReset((int) $u['id']);
        $m = Mailer::getInstance($this->context);
        $m->notify($u['email'], 'Set a new password', $m->layout('Set a new password',
            ['Someone (we hope you) asked for a new password. The link works for 2 hours.', 'If it was not you, do nothing: your password stays as it is.'],
            'Set a new password', $m->url('/login/reset/?t=' . $token)));
    }
    public function signInAs(int $id): void
    {
        $this->context->session->set('csrf', '');
        session_regenerate_id(true);
        $this->context->session->setUserID((string) $id);
        Users::getInstance($this->context)->loginOk($id);
        $this->context->forgetUser();
    }
    public function signOut(): void
    {
        $this->context->session->destroy();
        $this->context->forgetUser();
    }
}
