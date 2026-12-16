<?php

namespace App\Controllers\Admin;

use \Gelembjuk\EasyApp\Response\RedirectResponse;
use \App\Database\Messages as MessagesTable;

/**
 * What came through the contact form (module «contact»). Opening a message marks it read.
 *
 *   GET  /admin/messages/[?page=]
 *   GET  /admin/messages/view/{id}/
 *   POST /admin/messages/delete/{id}/
 */
class Messages extends Base {
    protected string $module = 'contact';
    protected string $section = 'messages';

    protected function get(int $page = 1)
    {
        $t = MessagesTable::getInstance($this->context);
        $per = 30;
        $page = max(1, $page);
        $rows = array_map(fn ($m) => $m + ['date' => \App\Handlers\Present::dateTime($m['created_at']), 'preview' => mb_substr($m['body'], 0, 90)],
            $t->all($per, ($page - 1) * $per));
        return $this->page('messages', ['rows' => $rows, 'pager' => \App\Controllers\Blog::pager($page, max(1, (int) ceil($t->countAll() / $per)), '/admin/messages/', [])], 'Messages');
    }
    protected function getView()
    {
        $t = MessagesTable::getInstance($this->context);
        $m = $t->get($this->id());
        if (!$m) {
            throw new \App\Exceptions\NotFound();
        }
        $t->markRead((int) $m['id']);
        $subject = 'Re: ' . ($m['subject'] !== '' ? $m['subject'] : 'your message to ' . $this->context->config->site_Name);
        return $this->page('message', ['m' => $m + ['date' => \App\Handlers\Present::dateTime($m['created_at'])],
            'reply' => 'mailto:' . rawurlencode($m['email']) . '?subject=' . rawurlencode($subject)], 'Message from ' . $m['name']);
    }
    protected function postDelete()
    {
        MessagesTable::getInstance($this->context)->delete($this->id());
        $this->flash('The message is deleted.');
        return new RedirectResponse('/admin/messages/');
    }
}
