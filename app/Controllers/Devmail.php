<?php

namespace App\Controllers;

/**
 * GET /devmail/ — the letters the site "sent" on a local copy (MAIL_MAILER = file), newest first,
 * and /devmail/?f=<file> shows one. Only where DEVSITE = true; 404 everywhere else.
 */
class Devmail extends Base {
    protected function beforeAction()
    {
        if (!$this->context->config->devSite) {
            throw new \App\Exceptions\NotFound();
        }
    }
    protected function get(string $f = '')
    {
        $dir = \App\Handlers\Mailer::getInstance($this->context)->fileDir();
        if ($f !== '') {
            $path = $dir . basename($f);
            if (!is_file($path)) {
                throw new \App\Exceptions\NotFound();
            }
            [$head, $body] = array_pad(explode("\n\n", (string) file_get_contents($path), 2), 2, '');
            return $this->raw('<!doctype html><meta charset="utf-8"><pre style="font:13px monospace;padding:12px;background:#eee;margin:0">'
                . htmlspecialchars($head) . '</pre>' . $body, 'text/html; charset=utf-8');
        }
        $files = array_reverse(glob($dir . '*.html') ?: []);
        $list = [];
        foreach (array_slice($files, 0, 100) as $file) {
            $fh = fopen($file, 'r');
            $to = trim(substr((string) fgets($fh), 3));
            $subject = trim(substr((string) fgets($fh), 8));
            fclose($fh);
            $list[] = ['file' => basename($file), 'to' => $to, 'subject' => $subject, 'when' => date('Y-m-d H:i:s', filemtime($file))];
        }
        return $this->page('Errors/devmail', ['letters' => $list, 'NOINDEX' => '1'], 'Local mail');
    }
}
