<?php

namespace App\Controllers\Admin;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Users as UsersTable;

/**
 * Accounts.
 *
 *   GET  /admin/users/[?q=&page=]
 *   POST /admin/users/admin/{id}/    on = 1|0: make an administrator or not
 *   POST /admin/users/block/{id}/    on = 1|0: a blocked account cannot sign in
 *
 * An administrator cannot take their own rights away or block themselves (so the site is never
 * left without one by a slip of the mouse).
 */
class Users extends Base {
    protected string $section = 'users';

    protected function get(string $q = '', int $page = 1)
    {
        $t = UsersTable::getInstance($this->context);
        $per = 50;
        $page = max(1, $page);
        $rows = array_map(fn ($u) => $u + ['date' => \App\Handlers\Present::date($u['created_at']), 'last' => \App\Handlers\Present::dateTime($u['last_login_at'])],
            $t->search($q, $per, ($page - 1) * $per));
        return $this->page('users', ['rows' => $rows, 'q' => $q, 'me' => (int) $this->context->user()['id'],
            'pager' => \App\Controllers\Blog::pager($page, max(1, (int) ceil($t->countSearch($q) / $per)), '/admin/users/', ['q' => $q])], 'Users');
    }
    protected function postAdmin(int $on = 0)
    {
        $u = $this->target();
        UsersTable::getInstance($this->context)->setAdmin((int) $u['id'], $on === 1);
        $this->flash($u['email'] . ($on === 1 ? ' is now an administrator.' : ' is no longer an administrator.'));
        return new RedirectResponse('/admin/users/');
    }
    protected function postBlock(int $on = 0)
    {
        $u = $this->target();
        UsersTable::getInstance($this->context)->setBlocked((int) $u['id'], $on === 1);
        $this->flash($u['email'] . ($on === 1 ? ' is blocked.' : ' is unblocked.'));
        return new RedirectResponse('/admin/users/');
    }
    private function target(): array
    {
        $u = UsersTable::getInstance($this->context)->get($this->id());
        if (!$u) {
            throw new \App\Exceptions\NotFound();
        }
        if ((int) $u['id'] === (int) $this->context->user()['id']) {
            throw new \App\Exceptions\BadRequest('You cannot change your own account here.');
        }
        return $u;
    }
}
