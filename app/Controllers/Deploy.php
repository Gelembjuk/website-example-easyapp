<?php

namespace App\Controllers;

/**
 * POST /deploy/hook/ — for hosting without SSH, where nobody can run `php cli.php` on the server.
 * deploy/deploy-ftp.sh calls it after uploading: it brings the database up to date and clears
 * the compiled templates. Off while DEPLOY_HOOK_TOKEN is empty; the token (32+ characters) comes
 * in the X-Deploy-Token header.
 */
class Deploy extends Base {
    protected function beforePostAction()
    {
    }
    protected function postHook()
    {
        $want = (string) $this->context->config->deploy_Hook_Token;
        $sent = (string) $this->request->getHeaderValue('X-Deploy-Token');
        if (strlen($want) < 32 || !hash_equals($want, $sent)) {
            usleep(500000);
            throw new \App\Exceptions\NotFound();
        }
        $log = \App\Handlers\DBMigrate::getInstance($this->context)->migrate();
        foreach (glob($this->context->rootDir() . 'storage/template_compile/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        $log[] = 'compiled templates cleared';
        return $this->raw(implode("\n", $log) . "\n", 'text/plain; charset=utf-8');
    }
}
