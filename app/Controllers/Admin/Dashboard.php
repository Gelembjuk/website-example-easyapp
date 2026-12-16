<?php

namespace App\Controllers\Admin;

use \App\Database\Messages;
use \App\Database\Orders;
use \App\Database\Products;

/** GET /admin/ — what needs attention: orders waiting, money this month, unread messages, low stock. */
class Dashboard extends Base {
    protected string $section = 'dashboard';

    protected function get()
    {
        $c = $this->context->config;
        $present = $this->present();
        $data = ['shop' => $c->module('shop'), 'contact' => $c->module('contact'), 'blog' => $c->module('blog')];
        if ($data['shop']) {
            $orders = Orders::getInstance($this->context);
            $data['by_status'] = $orders->countByStatus();
            $data['revenue'] = $present->money($orders->revenue(30));
            $data['recent'] = array_map(fn ($o) => $o + ['total_txt' => $present->money((int) $o['total'], $o['currency']), 'status_label' => Orders::STATUSES[$o['status']],
                'date' => \App\Handlers\Present::dateTime($o['created_at'])], $orders->all('', '', 8, 0));
            $data['low'] = Products::getInstance($this->context)->lowStock(3, 8);
        }
        if ($data['contact']) {
            $data['unread'] = Messages::getInstance($this->context)->unread();
            $data['messages'] = array_slice(array_filter(Messages::getInstance($this->context)->all(5, 0), fn ($m) => $m['read_at'] === null), 0, 5);
        }
        $data['posts'] = $data['blog'] ? \App\Database\Posts::getInstance($this->context)->countPublished() : 0;
        return $this->page('dashboard', $data, 'Dashboard');
    }
}
