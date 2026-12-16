<?php

namespace App;

use \Gelembjuk\EasyApp\Request\AbstractRequest as AbstractRequest;
use \Gelembjuk\EasyApp\Present\JSONPresenter as JSONPresenter;

/**
 * URLs are /{controller}/{method}/{id}/{rest}, always with a trailing slash. A leading /api/
 * switches the answer to JSON. App\Action turns them into controllers.
 */
class LinksManager extends \Gelembjuk\EasyApp\LinksManager {
    /**
     * @var \App\Context
     */
    protected \Gelembjuk\EasyApp\Context $context;

    public function makeHomeUrl()
    {
        return $this->makeUrl();
    }
    public function makeUrl($controller = '', $method = '', $id = '', $params = [], $objecttitle = '')
    {
        $url = '/';
        foreach ([$controller, $method, $id] as $part) {
            if ((string) $part === '') {
                break;
            }
            $url .= rawurlencode((string) $part) . '/';
        }
        if (count($params) > 0) {
            $url .= '?' . http_build_query($params);
        }
        return $url;
    }
    public function makeAbsoluteUrl($controller = '', $method = '', $id = '', $params = [])
    {
        return $this->context->config->absoluteBase() . $this->makeUrl($controller, $method, $id, $params);
    }
    /** [first part, second, third, the rest joined by /]. Sets the request's `id` from the third part. */
    public function parseEndpoint(AbstractRequest $request)
    {
        $endpoint = trim($request->getEndpoint() ?? '', '/');
        $parts = $endpoint === '' ? [] : explode('/', $endpoint);

        if (($parts[0] ?? '') === 'api') {
            $request->withPresentFormat(JSONPresenter::OUTPUT_FORMAT);
            array_shift($parts);
        }
        if (!$parts) {
            return ['', '', '', ''];
        }
        $controller = strtolower(trim($parts[0]));
        $method = trim($parts[1] ?? '');
        $id = trim($parts[2] ?? '');
        if ($id !== '') {
            $request->set('id', $id);
        }
        return [$controller, $method, $id, implode('/', array_slice($parts, 3))];
    }
}
