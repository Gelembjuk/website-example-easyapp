<?php

namespace App;

use \Gelembjuk\EasyApp\Response\Response as Response;
use \Gelembjuk\EasyApp\Response\ErrorResponse as ErrorResponse;
use \Gelembjuk\EasyApp\Exceptions\UnauthorizedException as UnauthorizedException;

/**
 * The router: which controller and method answer a URL.
 *
 * The usual rule is /{controller}/{method}/{id}/: /cart/add/ → Controllers\Cart::postAdd(),
 * /admin/products/edit/5/ → Controllers\Admin\Products::getEdit() with id=5. Only the
 * controllers in PUBLIC answer from the address bar; a new public controller goes there.
 *
 * Short forms:
 *   /blog/{slug}/            a post            (Blog::getPost)
 *   /shop/{slug}/            a product         (Shop::getProduct)
 *   /order/{token}/          an order's page   (Order::get, the token is the secret link from the email)
 *   /sitemap.xml /robots.txt Seo
 *   /{slug}/                 any other single word is a static page (Page): it must stay the LAST rule
 */
class Action extends \Gelembjuk\EasyApp\Action {
    /**
     * @var \App\Context
     */
    public \Gelembjuk\EasyApp\Context $context;

    /** URL word => controller class. */
    public const PUBLIC = [
        'blog' => Controllers\Blog::class,
        'shop' => Controllers\Shop::class,
        'cart' => Controllers\Cart::class,
        'checkout' => Controllers\Checkout::class,
        'order' => Controllers\Order::class,
        'contact' => Controllers\Contact::class,
        'login' => Controllers\Login::class,
        'register' => Controllers\Register::class,
        'me' => Controllers\Me::class,
        'stripe' => Controllers\Stripe::class,
        'deploy' => Controllers\Deploy::class,
        'devmail' => Controllers\Devmail::class,
    ];
    /** /admin/{section}/ => controller class. */
    public const ADMIN = [
        '' => Controllers\Admin\Dashboard::class,
        'posts' => Controllers\Admin\Posts::class,
        'categories' => Controllers\Admin\Categories::class,
        'products' => Controllers\Admin\Products::class,
        'orders' => Controllers\Admin\Orders::class,
        'pages' => Controllers\Admin\Pages::class,
        'messages' => Controllers\Admin\Messages::class,
        'users' => Controllers\Admin\Users::class,
    ];

    protected function detectControllerFromInput(): array|null
    {
        [$controller, $method, $id, $rest] = $this->context->linksManager->parseEndpoint($this->request);

        if ($controller === '' && !empty($this->defaultControllerClass) && !empty($this->request->getString('command'))) {
            // cli.php: the command names the method of Controllers\Cli.
            return [$this->defaultControllerClass, $this->request->getString('command'), ''];
        }
        switch ($controller) {
            case '':
                return [Controllers\Root::class, '', ''];
            case 'sitemap.xml':
                return [Controllers\Seo::class, 'sitemap', ''];
            case 'robots.txt':
                return [Controllers\Seo::class, 'robots', ''];
            case 'admin':
                $section = strtolower($method);
                if (!isset(self::ADMIN[$section])) {
                    return [Controllers\Page::class, 'missing', ''];
                }
                // /admin/{section}/{method}/{id}/
                $parts = explode('/', trim((string) $this->request->getEndpoint(), '/'));
                if (isset($parts[3]) && $parts[3] !== '') {
                    $this->request->set('id', $parts[3]);
                }
                return [self::ADMIN[$section], $this->methodWord($id), ''];
            case 'blog':
                if (!in_array($method, ['', 'category', 'feed'], true)) {
                    $this->request->set('slug', $method);
                    return [Controllers\Blog::class, 'post', ''];
                }
                break;
            case 'shop':
                if (!in_array($method, ['', 'category'], true)) {
                    $this->request->set('slug', $method);
                    return [Controllers\Shop::class, 'product', ''];
                }
                break;
            case 'order':
                $this->request->set('token', $method);
                return [Controllers\Order::class, '', ''];
        }
        if (isset(self::PUBLIC[$controller])) {
            return [self::PUBLIC[$controller], $this->methodWord($method), $rest];
        }
        // Any other address may be a static page: /about/, /privacy/ ...
        $this->request->set('slug', $method === '' ? $controller : '');
        return [Controllers\Page::class, '', ''];
    }
    /** A URL word as a method name part: letters only, so /cart/add/ → postAdd, nothing else gets through. */
    private function methodWord(string $word): string
    {
        return preg_match('/^[a-z]+$/i', $word) ? $word : ($word === '' ? '' : 'missing');
    }
    protected function exceptionToResponse(\Exception $e, $present_format): ?Response
    {
        if ($e instanceof UnauthorizedException) {
            return new ErrorResponse($e->getMessage(), $e, 401);
        }
        return null;
    }
}
