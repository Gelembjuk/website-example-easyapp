<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Handlers\Contact as ContactHandler;

/**
 * The contact form (module «contact»). The rules and the spam guard are in Handlers\Contact.
 *
 *   GET  /contact/        the form
 *   POST /contact/        name, email, subject, body (+ website: the hidden field only bots fill)
 *   GET  /contact/sent/   «thank you»
 */
class Contact extends Base {
    protected string $module = 'contact';
    protected string $section = 'contact';

    protected function get()
    {
        $u = $this->context->user();
        return $this->form(['name' => $u['name'] ?? '', 'email' => $u['email'] ?? '', 'subject' => '', 'body' => ''], []);
    }
    private function form(array $v, array $errors)
    {
        ContactHandler::getInstance($this->context)->formShown();
        return $this->page('Contact/form', ['v' => $v, 'errors' => $errors, 'csrf' => $this->csrf()], 'Contact', 'Write to ' . $this->context->config->site_Name . '.');
    }
    protected function post(string $name = '', string $email = '', string $subject = '', string $body = '', string $website = '')
    {
        $ip = $this->request->getClientIp(); // REMOTE_ADDR, or the visitor behind a proxy listed in TRUSTEDPROXIES
        $r = ContactHandler::getInstance($this->context)->submit($name, $email, $subject, $body, $website, $ip);
        if (isset($r['errors'])) {
            return $this->form(compact('name', 'email', 'subject', 'body'), $r['errors']);
        }
        return new RedirectResponse('/contact/sent/');
    }
    protected function getSent()
    {
        return $this->page('Contact/sent', ['NOINDEX' => '1'], 'Thank you');
    }
}
