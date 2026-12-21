<?php

namespace App\Shared\Http;

use App\Shared\Security\AuthUser;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/** Token buckets for abuse-prone endpoints, keyed by user id when signed in and by client IP otherwise. */
final class RateLimitListener
{
    /** method, path prefix, path must contain, capacity, refill window */
    private const array RULES = [
        ['POST', '/api/v1/auth/login', null, 10, '5 minutes'],
        ['POST', '/api/v1/auth/register', null, 5, '1 hour'],
        ['GET', '/api/v1/auth/google', null, 30, '5 minutes'],
        ['POST', '/api/v1/auth/google/complete', null, 10, '1 hour'],
        ['POST', '/api/v1/auth/guest', null, 20, '1 hour'],
        ['POST', '/api/v1/me/challenges', '/completions', 30, '10 minutes'],
        ['POST', '/api/v1/media/upload-intents', null, 30, '1 hour'],
        ['POST', '/api/v1/posts', null, 40, '1 hour'],
        ['POST', '/api/v1/discussions', null, 40, '1 hour'],
        ['POST', '/api/v1/reports', null, 20, '1 hour'],
        ['POST', '/api/v1/me/billing/subscriptions', null, 10, '1 hour'],
        // Each delivery costs a call to PayPal for the signature check, so one address cannot flood it.
        ['POST', '/api/v1/billing/paypal/webhook', null, 300, '1 minute'],
        ['POST', '/api/v1/business/pilot-requests', null, 8, '1 hour'],
        ['POST', '/api/v1/business/events', null, 120, '10 minutes'],
    ];

    /** @var array<int, RateLimiterFactory> */
    private array $factories = [];

    public function __construct(
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
        private readonly Security $security,
        #[Autowire('%env(bool:RATE_LIMIT_ENABLED)%')] private readonly bool $enabled,
    ) {
    }

    // Login is handled by the firewall (priority 8), so this must run first.
    #[AsEventListener(KernelEvents::REQUEST, priority: 9)]
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$this->enabled || !$event->isMainRequest()) {
            return;
        }
        foreach (self::RULES as $i => [$method, $prefix, $contains, $capacity, $window]) {
            $path = $request->getPathInfo();
            if ($request->getMethod() !== $method || !str_starts_with($path, $prefix) || (null !== $contains && !str_contains($path, $contains))) {
                continue;
            }
            $this->factories[$i] ??= new RateLimiterFactory([
                'id' => 'rule'.$i,
                'policy' => 'token_bucket',
                'limit' => $capacity,
                'rate' => ['interval' => $window, 'amount' => $capacity],
            ], new CacheStorage($this->cache));
            if (!$this->factories[$i]->create($this->clientKey($request))->consume()->isAccepted()) {
                $response = Problem::response(429, 'rate_limited', 'Too many requests, slow down a little');
                $response->headers->set('Retry-After', '60');
                $event->setResponse($response);

                return;
            }
        }
    }

    private function clientKey(Request $request): string
    {
        $user = $this->security->getUser();

        return $user instanceof AuthUser ? 'u'.$user->id : 'ip'.$request->getClientIp();
    }
}
