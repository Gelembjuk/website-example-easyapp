<?php

namespace App\Controllers;

use \Gelembjuk\EasyApp\Response\Response as Response;
use \Gelembjuk\EasyApp\Response\DataResponse as DataResponse;
use \Gelembjuk\EasyApp\Response\ErrorResponse as ErrorResponse;
use \Gelembjuk\EasyApp\Response\RedirectResponse as RedirectResponse;
use \Gelembjuk\EasyApp\Present\HTMLPresenter as HTMLPresenter;
use \App\Handlers\Present;

/**
 * What every page of the site shares: the layout and its data, the CSRF check, the module switch,
 * the error pages, flash messages and safe redirects.
 */
abstract class Base extends \Gelembjuk\EasyApp\Controller {
    /**
     * @var \App\Context
     */
    public \Gelembjuk\EasyApp\Context $context;

    protected $baseHTMLTemplate = '_outer/default';

    /** blog | shop | contact: the whole controller answers 404 while that module is off (.env SITE_MODULE_*). */
    protected string $module = '';

    /** The menu item the page belongs to (the header highlights it). */
    protected string $section = '';

    protected function beforeAction()
    {
        if ($this->module !== '' && !$this->context->config->module($this->module)) {
            throw new \App\Exceptions\NotFound();
        }
    }
    /**
     * Every POST from a browser carries the session's CSRF token, as the form field `csrf` or the
     * X-CSRF header. Controllers that take POSTs from elsewhere (Stripe, the deploy hook) turn it off
     * for that one method and check a signature or a token instead.
     */
    protected function beforePostAction()
    {
        $sent = (string) ($this->request->getString('csrf') ?: $this->request->getHeaderValue('X-CSRF'));
        if ($sent === '' || !hash_equals($this->csrf(), $sent)) {
            throw new \App\Exceptions\BadRequest('Your session has expired. Reload the page and try again.');
        }
    }
    /** The session's CSRF token (starts the session when there is none yet). */
    protected function csrf(): string
    {
        $token = (string) $this->context->session->get('csrf');
        if ($token === '') {
            $token = bin2hex(random_bytes(16));
            $this->context->session->set('csrf', $token);
        }
        return $token;
    }
    protected function exceptionToResponse(\Exception $e): ?Response
    {
        $html = $this->decideOutputFormat() === HTMLPresenter::OUTPUT_FORMAT;
        if ($e instanceof \Gelembjuk\EasyApp\Exceptions\NotFoundException) {
            $e = new \App\Exceptions\NotFound();
        }
        if ($e instanceof \Gelembjuk\EasyApp\Exceptions\UnauthorizedException) {
            return null;
        }
        // the code set on the exception, else its class default (MethodNotAllowedException = 405)
        $code = $e instanceof \Gelembjuk\EasyApp\Exceptions\Exception ? ((int)$e->getStatusCode() ?: (int)$e->getDefaulStatusCode()) : 0;
        if ($code >= 400 && $code < 500) {
            if (!$html) {
                return new ErrorResponse($e->getMessage(), $e, $code);
            }
            $title = $code === 404 ? 'Page not found' : ($code === 403 ? 'Not allowed' : 'Something is not right');
            $message = $code === 404 && in_array($e->getMessage(), ['Not found', 'Not Found', ''], true)
                ? 'There is nothing at this address. It may have moved, or the link has a typo.' : $e->getMessage();
            return $this->errorPage(['code' => $code, 'heading' => $title, 'message' => $message], $title)->withHttpCode($code);
        }
        // Anything else is a bug or a broken server: log it, show a calm page, keep details for debug mode.
        $this->context->errorLogger->error(get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
        if (!$html) {
            return new ErrorResponse($this->context->inDebugMode() ? $e->getMessage() : 'Server error', $e, 500);
        }
        return $this->errorPage(['code' => 500, 'heading' => 'Something went wrong',
            'message' => 'We could not show this page. Please try again in a minute.',
            'debug' => $this->context->inDebugMode() ? get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() : ''],
            'Error')->withHttpCode(500);
    }
    /**
     * Error pages always use the public layout, also inside /admin/ (a customer who tries /admin/
     * gets the same 404 as any missing page). self:: skips a child's page(), which would add its prefix.
     */
    private function errorPage(array $data, string $title): DataResponse
    {
        return self::page('Errors/error', $data + ['NOINDEX' => '1'], $title)->withBaseTemplate('_outer/default');
    }
    protected function beforePresenting(Response $response, $presenterFormat): Response
    {
        if ($presenterFormat != HTMLPresenter::OUTPUT_FORMAT || !($response instanceof DataResponse)) {
            return $response;
        }
        if (!$response->hasBaseTemplate() && !$response->hasCompleteResponse()) {
            $response->withBaseTemplate($this->baseHTMLTemplate);
        }
        $config = $this->context->config;
        $user = $this->context->user();
        $public = $this->context->webPublicPath;
        $response->set('ASSETV', max(@filemtime($public . 'css/site.css') ?: 0, @filemtime($public . 'js/site.js') ?: 0));
        $response->set('SITE', (string) $config->site_Name);
        $response->set('TAGLINE', (string) $config->site_Tagline);
        $response->set('BASEURL', $config->absoluteBase());
        $response->set('MODULES', ['blog' => $config->module('blog'), 'shop' => $config->module('shop'), 'contact' => $config->module('contact')]);
        $response->set('ME', $user ? ['id' => (int) $user['id'], 'name' => $user['name'], 'admin' => $user['is_admin'] === 'y',
            'confirmed' => $user['email_confirmed_at'] !== null, 'email' => $user['email']] : null);
        $response->set('CSRF', $user ? $this->csrf() : '');
        $response->set('SECTION', $this->section);
        $response->set('YEAR', date('Y'));
        $here = (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '#');
        $response->set('HERE', $here);
        $response->set('CART_COUNT', $config->module('shop') ? \App\Handlers\Cart::getInstance($this->context)->count() : 0);
        $menu = \App\Database\Pages::getInstance($this->context)->navigation();
        $response->set('MENU_PAGES', $menu['menu']);
        $response->set('FOOTER_PAGES', $menu['footer']);
        $flash = $this->context->session->get('flash');
        if ($flash) {
            $this->context->session->delete('flash');
        }
        $response->set('FLASH', (string) $flash);
        if (!$response->get('TITLE')) {
            $response->set('TITLE', $config->site_Name . ' · ' . $config->site_Tagline);
        }
        if (!$response->get('DESCRIPTION')) {
            $response->set('DESCRIPTION', (string) $config->site_Description);
        }
        if (!$response->get('CANONICAL')) {
            $response->set('CANONICAL', $config->absoluteBase() . (string) strtok($here, '?'));
        }
        foreach (['OG_IMAGE', 'OG_TYPE', 'JSONLD', 'NOINDEX'] as $key) {
            if ($response->get($key) === null) {
                $response->set($key, '');
            }
        }
        return $response;
    }
    /** A page of the site: a template in resources/views/ and its data. $title is the page's own part of <title>. */
    protected function page(string $template, array $data, string $title = '', string $description = ''): DataResponse
    {
        if ($title !== '') {
            $data['TITLE'] = $title . ' · ' . $this->context->config->site_Name;
        }
        if ($description !== '') {
            $data['DESCRIPTION'] = $description;
        }
        return (new DataResponse($data))->withTemplate($template);
    }
    /** Action::methodWord() turns an address word that is not a method name into «missing»: a quiet 404, no error in the log. */
    protected function getMissing()
    {
        throw new \App\Exceptions\NotFound();
    }
    protected function postMissing()
    {
        throw new \App\Exceptions\NotFound();
    }
    protected function flash(string $message): void
    {
        $this->context->session->set('flash', $message);
    }
    /** Back to $back when it is a path on this site, else to $default (never to another site). */
    protected function back(string $back, string $default = '/'): RedirectResponse
    {
        if ($back === '' || $back[0] !== '/' || str_starts_with($back, '//') || preg_match('/[\r\n\\\\]/', $back)) {
            $back = $default;
        }
        return new RedirectResponse($back);
    }
    protected function present(): Present
    {
        return Present::getInstance($this->context);
    }
    /** A raw answer (XML, plain text) that skips the layout. */
    protected function raw(string $body, string $contentType): DataResponse
    {
        return (new DataResponse([], '', $body))->withPresenter(\Gelembjuk\EasyApp\Present\RawPresenter::OUTPUT_FORMAT)
            ->withHeader('Content-Type', $contentType);
    }
}
