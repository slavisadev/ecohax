<?php

namespace App\Shared\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Double-submit CSRF protection for the SPA: the XSRF-TOKEN cookie is readable by the page, which echoes it
 * in the X-XSRF-TOKEN header on every unsafe request. A cross-site page can send the cookie but cannot read it.
 */
final class CsrfListener
{
    private const string COOKIE = 'XSRF-TOKEN';

    /** Called by PayPal's servers, which have no cookie. The handler checks PayPal's signature instead. */
    private const string PAYPAL_WEBHOOK = '/api/v1/billing/paypal/webhook';

    public function __construct(#[Autowire('%env(bool:COOKIE_SECURE)%')] private readonly bool $secure)
    {
    }

    // Before the firewall (priority 8), so the JSON login endpoint is covered too.
    #[AsEventListener(KernelEvents::REQUEST, priority: 20)]
    public function check(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isMethodSafe() || !str_starts_with($request->getPathInfo(), '/api/')
            || self::PAYPAL_WEBHOOK === $request->getPathInfo()) {
            return;
        }
        $cookie = (string) $request->cookies->get(self::COOKIE, '');
        $header = (string) $request->headers->get('X-XSRF-TOKEN', '');
        if ('' === $cookie || !hash_equals($cookie, $header)) {
            $event->setResponse(Problem::response(403, 'csrf', 'Your session expired, please reload the page', $request->getPathInfo()));
        }
    }

    #[AsEventListener(KernelEvents::RESPONSE)]
    public function issue(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), '/api/') || $request->cookies->has(self::COOKIE)
            || self::PAYPAL_WEBHOOK === $request->getPathInfo()) {
            return;
        }
        $event->getResponse()->headers->setCookie(Cookie::create(self::COOKIE, bin2hex(random_bytes(18)))
            ->withPath('/')->withSecure($this->secure)->withHttpOnly(false)->withSameSite(Cookie::SAMESITE_LAX));
    }
}
