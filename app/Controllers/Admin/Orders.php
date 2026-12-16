<?php

namespace App\Controllers\Admin;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Orders as OrdersTable;
use \App\Handlers\Shop;

/**
 * Orders (module «shop»). The status changes only along Handlers\Shop::NEXT; cancelling gives the
 * stock back; «paid» and «shipped» email the customer.
 *
 *   GET  /admin/orders/[?status=&q=&page=]
 *   GET  /admin/orders/view/{id}/
 *   POST /admin/orders/status/{id}/   to
 *   POST /admin/orders/note/{id}/     admin_note (only admins see it)
 */
class Orders extends Base {
    protected string $module = 'shop';
    protected string $section = 'orders';

    protected function get(string $status = '', string $q = '', int $page = 1)
    {
        $t = OrdersTable::getInstance($this->context);
        $per = 30;
        $page = max(1, $page);
        $present = $this->present();
        $rows = array_map(fn ($o) => $o + ['total_txt' => $present->money((int) $o['total'], $o['currency']), 'status_label' => OrdersTable::STATUSES[$o['status']],
            'date' => \App\Handlers\Present::dateTime($o['created_at'])], $t->all($status, $q, $per, ($page - 1) * $per));
        return $this->page('orders', ['rows' => $rows, 'status' => $status, 'q' => $q, 'statuses' => OrdersTable::STATUSES, 'counts' => $t->countByStatus(),
            'pager' => \App\Controllers\Blog::pager($page, max(1, (int) ceil($t->countAll($status, $q) / $per)), '/admin/orders/', ['status' => $status, 'q' => $q])], 'Orders');
    }
    private function order(): array
    {
        $o = OrdersTable::getInstance($this->context)->get($this->id());
        if (!$o) {
            throw new \App\Exceptions\NotFound();
        }
        return $o;
    }
    protected function getView()
    {
        $o = $this->order();
        $next = [];
        foreach (Shop::NEXT[$o['status']] as $s) {
            $next[$s] = OrdersTable::STATUSES[$s];
        }
        $customer = $o['user_id'] ? \App\Database\Users::getInstance($this->context)->get((int) $o['user_id']) : null;
        return $this->page('order', \App\Controllers\Order::view($this->context, $o) + ['next' => $next, 'customer' => $customer,
            'paid_at' => \App\Handlers\Present::dateTime($o['paid_at'])], 'Order ' . $o['number']);
    }
    protected function postStatus(string $to = '')
    {
        $o = $this->order();
        $error = Shop::getInstance($this->context)->changeStatus($o, $to);
        $this->flash($error !== '' ? $error : 'Order ' . $o['number'] . ' is now «' . OrdersTable::STATUSES[$to] . '».');
        return new RedirectResponse('/admin/orders/view/' . $o['id'] . '/');
    }
    protected function postNote(string $admin_note = '')
    {
        $o = $this->order();
        OrdersTable::getInstance($this->context)->setAdminNote((int) $o['id'], mb_substr(trim($admin_note), 0, 1000));
        $this->flash('The note is saved.');
        return new RedirectResponse('/admin/orders/view/' . $o['id'] . '/');
    }
}
