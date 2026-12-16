<?php

namespace App\Controllers\Admin;

use \Gelembjuk\EasyApp\Response\DataResponse;

/**
 * The admin panel at /admin/: only for accounts with users.is_admin = 'y'
 * (php cli.php admin-create, or Admin → Users). Someone signed in without it gets 404, so the
 * panel does not even show that it exists.
 *
 * Its own layout (_outer/admin.htm) and menu. A section that belongs to a module that is off
 * ($module) answers 404 and leaves the menu.
 */
abstract class Base extends \App\Controllers\Signed {
    protected $baseHTMLTemplate = '_outer/admin';

    protected function beforeAction()
    {
        parent::beforeAction();
        if (!$this->context->isAdmin()) {
            throw new \App\Exceptions\NotFound();
        }
    }
    protected function page(string $template, array $data, string $title = '', string $description = ''): DataResponse
    {
        $data['NOINDEX'] = '1';
        $data['csrf'] = $this->csrf();
        $c = $this->context->config;
        $data['ADMIN_PENDING'] = $c->module('shop') ? (int) (\App\Database\Orders::getInstance($this->context)->countByStatus()['pending'] ?? 0) : 0;
        $data['ADMIN_UNREAD'] = $c->module('contact') ? \App\Database\Messages::getInstance($this->context)->unread() : 0;
        return parent::page('Admin/' . $template, $data, $title !== '' ? $title . ' · Admin' : 'Admin');
    }
    /** The id from /admin/{section}/{method}/{id}/ (0 = a new record). */
    protected function id(): int
    {
        return max(0, (int) $this->request->getString('id'));
    }
}
