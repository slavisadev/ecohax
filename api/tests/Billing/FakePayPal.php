<?php

namespace App\Tests\Billing;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Stands in for the PayPal REST API behind a MockHttpClient, so no test reaches paypal.com.
 * Holds subscriptions and sales in memory and records every request.
 */
final class FakePayPal
{
    /** @var list<string> "METHOD /path" of every request, the token request included */
    public array $calls = [];
    /** @var array<string, array> subscriptions by id, in the shape PayPal returns them */
    public array $subscriptions = [];
    /** @var array<string, array> sales by id */
    public array $sales = [];
    /** @var list<array{id: string, url: string}> */
    public array $webhooks = [];
    /** @var list<array{id: string, reason: string}> */
    public array $cancelled = [];
    /** @var list<array> decoded bodies of the subscription create requests */
    public array $created = [];
    /** The body of the last signature check, as it arrived. */
    public string $verifyBody = '';
    public string $verification = 'SUCCESS';
    /** PayPal cannot be reached at all. */
    public bool $unreachable = false;
    /** PayPal answers 500 to every cancel request. */
    public bool $cancelFails = false;

    private int $sequence = 0;

    public function __construct(private readonly string $host = 'https://api-m.sandbox.paypal.com')
    {
    }

    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        if (!str_starts_with($url, $this->host.'/')) {
            throw new \LogicException('Request to an unexpected host: '.$url);
        }
        $path = substr($url, \strlen($this->host));
        $this->calls[] = $method.' '.$path;
        if ($this->unreachable) {
            return new MockResponse('', ['error' => 'Connection refused']);
        }
        $body = \is_string($options['body'] ?? null) ? $options['body'] : '';
        $json = json_decode($body, true) ?? [];

        if ('POST /v1/oauth2/token' === $method.' '.$path) {
            return self::answer(200, ['access_token' => 'fake-token', 'expires_in' => 32400]);
        }
        if (!\in_array('Authorization: Bearer fake-token', $options['headers'] ?? [], true)) {
            return self::answer(401, ['name' => 'AUTHENTICATION_FAILURE']);
        }

        if (preg_match('#^/v1/billing/subscriptions/([^/]+)(/cancel)?$#', $path, $m)) {
            $id = rawurldecode($m[1]);
            if (!isset($this->subscriptions[$id])) {
                return self::answer(404, ['name' => 'RESOURCE_NOT_FOUND']);
            }
            if ('GET' === $method && !isset($m[2])) {
                return self::answer(200, $this->subscriptions[$id]);
            }
            if ('POST' === $method && isset($m[2])) {
                if ($this->cancelFails) {
                    return self::answer(500, ['name' => 'INTERNAL_SERVER_ERROR']);
                }
                if ('ACTIVE' !== $this->subscriptions[$id]['status'] && 'SUSPENDED' !== $this->subscriptions[$id]['status']) {
                    return self::answer(422, ['name' => 'UNPROCESSABLE_ENTITY']);
                }
                $this->subscriptions[$id]['status'] = 'CANCELLED';
                $this->subscriptions[$id]['status_update_time'] = gmdate('Y-m-d\TH:i:s\Z');
                $this->cancelled[] = ['id' => $id, 'reason' => (string) ($json['reason'] ?? '')];

                return new MockResponse('', ['http_code' => 204]);
            }
        }
        if (preg_match('#^/v1/payments/sale/([^/]+)$#', $path, $m) && 'GET' === $method) {
            $sale = $this->sales[rawurldecode($m[1])] ?? null;

            return null === $sale ? self::answer(404, ['name' => 'INVALID_RESOURCE_ID']) : self::answer(200, $sale);
        }

        switch ($method.' '.$path) {
            case 'POST /v1/catalogs/products':
                return self::answer(201, ['id' => 'PROD-'.++$this->sequence]);
            case 'POST /v1/billing/plans':
                return self::answer(201, ['id' => 'P-'.++$this->sequence, 'status' => 'ACTIVE']);
            case 'POST /v1/billing/subscriptions':
                $id = 'I-'.++$this->sequence;
                $this->created[] = $json;
                $this->subscriptions[$id] = ['id' => $id, 'status' => 'APPROVAL_PENDING', 'plan_id' => $json['plan_id'], 'custom_id' => $json['custom_id']];

                return self::answer(201, $this->subscriptions[$id] + ['links' => [
                    ['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/webapps/billing/subscriptions?ba_token=BA-'.$this->sequence, 'method' => 'GET'],
                    ['rel' => 'self', 'href' => $this->host.'/v1/billing/subscriptions/'.$id, 'method' => 'GET'],
                ]]);
            case 'POST /v1/notifications/verify-webhook-signature':
                $this->verifyBody = $body;

                return self::answer(200, ['verification_status' => $this->verification]);
            case 'GET /v1/notifications/webhooks':
                return self::answer(200, ['webhooks' => $this->webhooks]);
            case 'POST /v1/notifications/webhooks':
                $this->webhooks[] = ['id' => 'WH-'.++$this->sequence, 'url' => $json['url']];

                return self::answer(201, end($this->webhooks));
        }

        throw new \LogicException('The fake PayPal has no answer for '.$method.' '.$path);
    }

    /** The member approved the checkout on paypal.com and the first payment went through. */
    public function approve(string $id, string $nextBilling = '+1 month'): void
    {
        $this->subscriptions[$id] = [
            'status' => 'ACTIVE',
            'start_time' => gmdate('Y-m-d\TH:i:s\Z'),
            'billing_info' => ['next_billing_time' => gmdate('Y-m-d\TH:i:s\Z', strtotime($nextBilling))],
        ] + $this->subscriptions[$id];
    }

    /** Requests of one kind, such as "POST /v1/billing/plans". */
    public function count(string $call): int
    {
        return \count(array_keys($this->calls, $call, true));
    }

    public function lastId(): string
    {
        return (string) array_key_last($this->subscriptions);
    }

    private static function answer(int $status, array $body): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => ['Content-Type' => 'application/json']]);
    }
}
