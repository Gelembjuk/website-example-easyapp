<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Response\Response as Response;
use \Gelembjuk\EasyApp\Response\RedirectResponse as RedirectResponse;
use \Gelembjuk\EasyApp\Exceptions\UnauthorizedException as UnauthorizedException;

/** Pages for people who are signed in. Not signed in: a page sends you to /login/, anything else gets 401. */
abstract class Signed extends Base {
    protected function beforeAction()
    {
        parent::beforeAction();
        if (!$this->context->isSignedIn()) {
            throw new UnauthorizedException('Please sign in');
        }
    }
    protected function exceptionToResponse(\Exception $e): ?Response
    {
        if ($e instanceof UnauthorizedException && strtoupper($this->request->getRequestMethod()) === 'GET') {
            return new RedirectResponse('/login/?back=' . rawurlencode((string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '#')));
        }
        return parent::exceptionToResponse($e);
    }
    protected function userId(): int
    {
        return (int) $this->context->user()['id'];
    }
}
