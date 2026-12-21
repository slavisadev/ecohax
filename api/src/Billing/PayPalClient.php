<?php

namespace App\Billing;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The PayPal REST calls the billing module needs (https://developer.paypal.com/docs/api/subscriptions/v1/).
 * The keys are read from the environment when the service is built, on every request, not when the image is built.
 */
final class PayPalClient
{
    public const array WEBHOOK_EVENTS = [
        'BILLING.SUBSCRIPTION.ACTIVATED',
        'BILLING.SUBSCRIPTION.UPDATED',
        'BILLING.SUBSCRIPTION.RE-ACTIVATED',
        'BILLING.SUBSCRIPTION.CANCELLED',
        'BILLING.SUBSCRIPTION.SUSPENDED',
        'BILLING.SUBSCRIPTION.EXPIRED',
        'BILLING.SUBSCRIPTION.PAYMENT.FAILED',
        'PAYMENT.SALE.COMPLETED',
    ];

    private const array HOSTS = ['sandbox' => 'https://api-m.sandbox.paypal.com', 'live' => 'https://api-m.paypal.com'];

    private readonly string $env;
    private readonly string $clientId;
    private readonly string $clientSecret;
    private readonly string $webhookId;

    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
        #[Autowire(env: 'default::PAYPAL_ENV')] ?string $env,
        #[Autowire(env: 'default::PAYPAL_CLIENT_ID')] ?string $clientId,
        #[Autowire(env: 'default::PAYPAL_CLIENT_SECRET')] #[\SensitiveParameter] ?string $clientSecret,
        #[Autowire(env: 'default::PAYPAL_WEBHOOK_ID')] ?string $webhookId,
    ) {
        $this->env = 'live' === strtolower(trim((string) $env)) ? 'live' : 'sandbox';
        $this->clientId = trim((string) $clientId);
        $this->clientSecret = trim((string) $clientSecret);
        $this->webhookId = trim((string) $webhookId);
    }

    /** "sandbox" or "live". Anything other than "live" in PAYPAL_ENV means sandbox. */
    public function env(): string
    {
        return $this->env;
    }

    public function hasKeys(): bool
    {
        return '' !== $this->clientId && '' !== $this->clientSecret;
    }

    public function hasWebhookId(): bool
    {
        return '' !== $this->webhookId;
    }

    public function createProduct(string $name, string $description): string
    {
        [$status, $data] = $this->call('POST', '/v1/catalogs/products',
            ['name' => $name, 'description' => $description, 'type' => 'SERVICE', 'category' => 'SOFTWARE'],
            ['PayPal-Request-Id' => 'ecohax-product-'.$this->env]);

        return $this->id($status, $data, 'POST /v1/catalogs/products');
    }

    public function createPlan(string $productId, string $slug, string $name, int $priceCents, string $currency): string
    {
        [$status, $data] = $this->call('POST', '/v1/billing/plans', [
            'product_id' => $productId,
            'name' => $name,
            'status' => 'ACTIVE',
            'billing_cycles' => [[
                'frequency' => ['interval_unit' => 'MONTH', 'interval_count' => 1],
                'tenure_type' => 'REGULAR',
                'sequence' => 1,
                'total_cycles' => 0,
                'pricing_scheme' => ['fixed_price' => ['value' => self::money($priceCents), 'currency_code' => $currency]],
            ]],
            'payment_preferences' => ['auto_bill_outstanding' => true, 'payment_failure_threshold' => 2],
        ], ['PayPal-Request-Id' => \sprintf('ecohax-plan-%s-%s-%d-%s', $this->env, $slug, $priceCents, $currency)]);

        return $this->id($status, $data, 'POST /v1/billing/plans');
    }

    /** @return array{id: string, approveUrl: string} */
    public function createSubscription(string $planId, string $customId, string $returnUrl, string $cancelUrl, string $requestId): array
    {
        [$status, $data] = $this->call('POST', '/v1/billing/subscriptions', [
            'plan_id' => $planId,
            'custom_id' => $customId,
            'application_context' => [
                'brand_name' => 'ecohax',
                'user_action' => 'SUBSCRIBE_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
            ],
        ], ['PayPal-Request-Id' => $requestId]);
        $id = $this->id($status, $data, 'POST /v1/billing/subscriptions');
        foreach ($data['links'] ?? [] as $link) {
            if ('approve' === ($link['rel'] ?? null) && self::isPayPalUrl((string) ($link['href'] ?? ''))) {
                return ['id' => $id, 'approveUrl' => $link['href']];
            }
        }
        throw new PayPalException('PayPal created the subscription without an approval link on paypal.com', $status);
    }

    /** The subscription as PayPal has it now, or null when PayPal does not know the id. */
    public function getSubscription(string $id): ?array
    {
        return $this->get('/v1/billing/subscriptions/'.rawurlencode($id));
    }

    /** A captured payment of a subscription, or null when PayPal does not know the id. */
    public function getSale(string $id): ?array
    {
        return $this->get('/v1/payments/sale/'.rawurlencode($id));
    }

    /** Stops future payments. A subscription that PayPal already ended counts as cancelled. */
    public function cancelSubscription(string $id, string $reason): void
    {
        $path = '/v1/billing/subscriptions/'.rawurlencode($id);
        [$status, $data] = $this->call('POST', $path.'/cancel', ['reason' => $reason]);
        if (204 === $status) {
            return;
        }
        if (422 === $status && \in_array($this->getSubscription($id)['status'] ?? null, ['CANCELLED', 'EXPIRED'], true)) {
            return;
        }
        throw self::refused($status, $data, 'POST '.$path.'/cancel');
    }

    /**
     * Asks PayPal whether a webhook delivery is authentic.
     *
     * The event goes back as the bytes that arrived. PayPal signs those bytes, so an event that was
     * decoded and encoded again can fail the check.
     *
     * @param array<string, string> $transmission auth_algo, cert_url, transmission_id, transmission_sig, transmission_time
     */
    public function verifyWebhook(array $transmission, string $rawEvent): bool
    {
        if (!$this->hasWebhookId()) {
            return false;
        }
        $fields = json_encode($transmission + ['webhook_id' => $this->webhookId], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        [$status, $data] = $this->call('POST', '/v1/notifications/verify-webhook-signature',
            body: substr($fields, 0, -1).',"webhook_event":'.$rawEvent.'}');
        if (200 !== $status) {
            throw self::refused($status, $data, 'POST /v1/notifications/verify-webhook-signature');
        }

        return 'SUCCESS' === ($data['verification_status'] ?? null);
    }

    /** The id of the webhook that points to the URL. Creates the webhook when PayPal has none for the URL. */
    public function ensureWebhook(string $url): string
    {
        [$status, $data] = $this->call('GET', '/v1/notifications/webhooks');
        if (200 !== $status) {
            throw self::refused($status, $data, 'GET /v1/notifications/webhooks');
        }
        foreach ($data['webhooks'] ?? [] as $webhook) {
            if ($url === ($webhook['url'] ?? null) && \is_string($webhook['id'] ?? null)) {
                return $webhook['id'];
            }
        }
        [$status, $data] = $this->call('POST', '/v1/notifications/webhooks',
            ['url' => $url, 'event_types' => array_map(fn (string $name) => ['name' => $name], self::WEBHOOK_EVENTS)]);

        return $this->id($status, $data, 'POST /v1/notifications/webhooks');
    }

    public static function isPayPalUrl(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        return 'https' === ($parts['scheme'] ?? null) && ('paypal.com' === $host || str_ends_with($host, '.paypal.com'));
    }

    private static function money(int $cents): string
    {
        return \sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    private function get(string $path): ?array
    {
        [$status, $data] = $this->call('GET', $path);

        return match ($status) {
            200 => $data,
            404 => null,
            default => throw self::refused($status, $data, 'GET '.$path),
        };
    }

    private function id(int $status, array $data, string $what): string
    {
        if (!\in_array($status, [200, 201], true) || !\is_string($data['id'] ?? null) || '' === $data['id']) {
            throw self::refused($status, $data, $what);
        }

        return $data['id'];
    }

    private static function refused(int $status, array $data, string $what): PayPalException
    {
        $error = \is_string($data['name'] ?? null) ? $data['name'] : '';

        return new PayPalException(\sprintf('PayPal answered %d%s to %s', $status, '' === $error ? '' : ' ('.$error.')', $what), $status, $error);
    }

    /** @return array{int, array} the HTTP status and the decoded body */
    private function call(string $method, string $path, ?array $json = null, array $headers = [], ?string $body = null, bool $retry = true): array
    {
        if (!$this->hasKeys()) {
            throw new PayPalException('The PayPal keys are not set');
        }
        $options = ['auth_bearer' => $this->token(), 'headers' => $headers + ['Accept' => 'application/json'], 'timeout' => 10, 'max_duration' => 20];
        if (null !== $json) {
            $options['json'] = $json;
        } elseif (null !== $body) {
            $options['body'] = $body;
            $options['headers']['Content-Type'] = 'application/json';
        }
        try {
            $response = $this->http->request($method, self::HOSTS[$this->env].$path, $options);
            $status = $response->getStatusCode();
            $text = $response->getContent(false);
        } catch (TransportExceptionInterface $e) {
            throw new PayPalException('PayPal could not be reached: '.$e->getMessage(), previous: $e);
        }
        if (401 === $status && $retry) {
            // The cached token was revoked or belongs to keys that changed.
            $this->cache->deleteItem($this->tokenKey());

            return $this->call($method, $path, $json, $headers, $body, false);
        }
        $data = '' === $text ? [] : json_decode($text, true);

        return [$status, \is_array($data) ? $data : []];
    }

    private function token(): string
    {
        $item = $this->cache->getItem($this->tokenKey());
        if ($item->isHit() && \is_string($item->get())) {
            return $item->get();
        }
        try {
            $response = $this->http->request('POST', self::HOSTS[$this->env].'/v1/oauth2/token', [
                'auth_basic' => [$this->clientId, $this->clientSecret],
                'headers' => ['Accept' => 'application/json'],
                'body' => ['grant_type' => 'client_credentials'],
                'timeout' => 10,
                'max_duration' => 20,
            ]);
            $status = $response->getStatusCode();
            $data = json_decode($response->getContent(false), true);
        } catch (TransportExceptionInterface $e) {
            throw new PayPalException('PayPal could not be reached: '.$e->getMessage(), previous: $e);
        }
        if (200 !== $status || !\is_string($data['access_token'] ?? null)) {
            throw new PayPalException(\sprintf('PayPal answered %d to the request for an access token (check the keys and PAYPAL_ENV)', $status), $status);
        }
        // PayPal tokens live for hours. Stop using one two minutes before it ends.
        $item->set($data['access_token'])->expiresAfter(max(60, (int) ($data['expires_in'] ?? 0) - 120));
        $this->cache->save($item);

        return $data['access_token'];
    }

    private function tokenKey(): string
    {
        return 'paypal.token.'.$this->env.'.'.substr(hash('sha256', $this->clientId), 0, 16);
    }
}
