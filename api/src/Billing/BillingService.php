<?php

namespace App\Billing;

use App\Events\AccountClosing;
use App\Shared\ApiException;
use App\Shared\AuditLog;
use App\Shared\Cursor;
use App\Shared\Time;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Uid\Uuid;

/**
 * Premium subscriptions paid through PayPal.
 *
 * A member is premium while a subscription of the current PayPal environment is ACTIVE, or was cancelled
 * or suspended and its paid period has not ended. PayPal is the source of truth: every status change is
 * read back from PayPal by subscription id, never taken from a webhook body or from the browser.
 */
final class BillingService
{
    private const string PREMIUM_SQL = "(s.status = 'ACTIVE' or (s.status in ('CANCELLED', 'SUSPENDED') and s.current_period_end > now()))";

    public function __construct(
        private readonly Connection $db,
        private readonly PayPalClient $paypal,
        private readonly AuditLog $audit,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'PUBLIC_URL')] private readonly string $publicUrl,
    ) {
    }

    /** Payments are offered when the keys are set and every active plan exists in the current PayPal environment. */
    public function enabled(): bool
    {
        $plans = $this->plans();

        return $this->paypal->hasKeys() && [] !== $plans && !\in_array(null, array_column($plans, 'paypal_plan_id'), true);
    }

    /** @return array{enabled: bool, plans: list<array>} */
    public function publicPlans(): array
    {
        if (!$this->enabled()) {
            return ['enabled' => false, 'plans' => []];
        }

        return ['enabled' => true, 'plans' => array_map(fn (array $p) => [
            'slug' => $p['slug'],
            'name' => $p['name'],
            'priceCents' => (int) $p['price_cents'],
            'currency' => $p['currency'],
            'interval' => strtolower($p['billing_interval']),
        ], $this->plans())];
    }

    public function isPremium(int $userId): bool
    {
        return (bool) $this->db->fetchOne(
            'select exists(select 1 from billing_subscriptions s where s.user_id = ? and s.paypal_env = ? and '.self::PREMIUM_SQL.')',
            [$userId, $this->paypal->env()],
        );
    }

    /** @return array{enabled: bool, premium: bool, subscription: array|null} */
    public function view(int $userId): array
    {
        // The subscription that gives premium comes first. A checkout that was never approved is not shown.
        $s = $this->db->fetchAssociative(
            'select s.*, p.name as plan_name, p.price_cents, p.currency, '.self::PREMIUM_SQL." as premium
             from billing_subscriptions s join billing_plans p on p.slug = s.plan_slug
             where s.user_id = ? and s.paypal_env = ? and s.started_at is not null
             order by (s.status = 'ACTIVE') desc, ".self::PREMIUM_SQL.' desc, s.id desc limit 1',
            [$userId, $this->paypal->env()],
        );

        return [
            'enabled' => $this->enabled(),
            'premium' => $s && $s['premium'],
            'subscription' => $s ? [
                'plan' => $s['plan_slug'],
                'planName' => $s['plan_name'],
                'priceCents' => (int) $s['price_cents'],
                'currency' => $s['currency'],
                'status' => $s['status'],
                'startedAt' => Time::iso($s['started_at']),
                'currentPeriodEnd' => Time::iso($s['current_period_end']),
                'cancelled' => 'CANCELLED' === $s['status'],
            ] : null,
        ];
    }

    /** Creates the subscription at PayPal. Returns the PayPal page where the member approves it. */
    public function subscribe(int $userId, string $planSlug): string
    {
        if (!$this->enabled()) {
            throw ApiException::notFound('Billing');
        }
        $plan = array_column($this->plans(), null, 'slug')[$planSlug] ?? throw ApiException::badRequest('unknown_plan', 'Unknown plan');
        // Two requests of one member wait for each other, so both cannot pass the check below.
        $this->db->fetchOne('select id from users where id = ? for update', [$userId]);
        // A checkout that the member approved a moment ago may still be pending here.
        $this->refresh($userId);
        if ($this->db->fetchOne("select 1 from billing_subscriptions where user_id = ? and paypal_env = ? and status = 'ACTIVE'", [$userId, $this->paypal->env()])) {
            throw ApiException::conflict('already_subscribed', 'You already have an active subscription');
        }
        try {
            $created = $this->paypal->createSubscription($plan['paypal_plan_id'], (string) $userId,
                $this->returnPage().'?paypal=return', $this->returnPage().'?paypal=cancel', Uuid::v4()->toRfc4122());
        } catch (PayPalException $e) {
            throw $this->unavailable($e);
        }
        $this->db->executeStatement(
            "insert into billing_subscriptions (user_id, plan_slug, paypal_env, paypal_subscription_id, status) values (?, ?, ?, ?, 'APPROVAL_PENDING')",
            [$userId, $planSlug, $this->paypal->env(), $created['id']],
        );

        return $created['approveUrl'];
    }

    /** The page of the site PayPal sends the member back to, from PUBLIC_URL. */
    public function returnPage(): string
    {
        return rtrim($this->publicUrl, '/').'/premium';
    }

    /** Reads the member's open subscriptions back from PayPal. Safe to call at any time. */
    public function sync(int $userId): array
    {
        if ($this->paypal->hasKeys()) {
            $this->refresh($userId);
        }

        return $this->view($userId);
    }

    /** Stops future payments. The member stays premium until the paid period ends. */
    public function cancel(int $userId): array
    {
        $s = $this->db->fetchAssociative(
            "select * from billing_subscriptions where user_id = ? and paypal_env = ? and status in ('ACTIVE', 'SUSPENDED')
             order by (status = 'ACTIVE') desc, id desc limit 1 for update",
            [$userId, $this->paypal->env()],
        );
        if (!$s) {
            throw ApiException::notFound('Subscription');
        }
        try {
            $this->paypal->cancelSubscription($s['paypal_subscription_id'], 'Cancelled by the member');
        } catch (PayPalException $e) {
            throw $this->unavailable($e);
        }
        $this->markCancelled((int) $s['id']);
        $this->audit->record($userId, 'billing.cancelled', 'USER', $userId, $s['paypal_subscription_id']);

        return $this->view($userId);
    }

    /**
     * Handles one PayPal webhook delivery. The caller answers 200 when this returns, so PayPal stops
     * sending the event. An exception makes PayPal send the event again later.
     *
     * @param array<string, string> $transmission the PayPal-* transmission headers
     */
    public function webhook(array $transmission, string $rawEvent): void
    {
        if (!$this->paypal->hasKeys() || !$this->paypal->hasWebhookId()) {
            throw ApiException::badRequest('webhook_not_configured', 'The PayPal webhook is not configured');
        }
        $event = json_decode($rawEvent, true);
        if (!\is_array($event) || !\is_string($event['id'] ?? null) || !\is_string($event['event_type'] ?? null) || \in_array('', $transmission, true)) {
            throw ApiException::badRequest('malformed_request', 'The request could not be read');
        }
        try {
            if (!$this->paypal->verifyWebhook($transmission, $rawEvent)) {
                throw ApiException::badRequest('bad_signature', 'The webhook signature could not be verified');
            }
            // A replay finds the row and stops. A failure below rolls the row back with the request.
            $first = $this->db->executeStatement(
                'insert into billing_webhook_events (paypal_event_id, event_type) values (?, ?) on conflict do nothing',
                [$event['id'], $event['event_type']],
            );
            if (0 === $first) {
                return;
            }
            $resource = \is_array($event['resource'] ?? null) ? $event['resource'] : [];
            if (str_starts_with($event['event_type'], 'BILLING.SUBSCRIPTION.')) {
                $this->refreshByPayPalId((string) ($resource['id'] ?? ''));
            } elseif ('PAYMENT.SALE.COMPLETED' === $event['event_type']) {
                $this->recordSale((string) ($resource['id'] ?? ''), (string) ($resource['billing_agreement_id'] ?? ''));
            }
        } catch (PayPalException $e) {
            throw $this->unavailable($e);
        }
    }

    /** An account that is suspended or deleted must not be billed again. */
    #[AsEventListener]
    public function onAccountClosing(AccountClosing $e): void
    {
        $open = $this->db->fetchAllAssociative(
            "select * from billing_subscriptions where user_id = ? and status in ('ACTIVE', 'SUSPENDED') for update", [$e->userId]);
        foreach ($open as $s) {
            // Sandbox subscriptions move no money, so one that the current keys cannot reach is only closed here.
            if ($s['paypal_env'] === $this->paypal->env() || 'live' === $s['paypal_env']) {
                try {
                    if ($s['paypal_env'] !== $this->paypal->env()) {
                        throw new PayPalException('The subscription belongs to the live PayPal environment and the API runs on sandbox keys');
                    }
                    $this->paypal->cancelSubscription($s['paypal_subscription_id'], 'Account closed');
                } catch (PayPalException $failure) {
                    $this->logger->error('PayPal subscription could not be cancelled for a closing account', ['user' => $e->userId, 'exception' => $failure]);
                    throw ApiException::conflict('subscription_cancel_failed',
                        'The PayPal subscription of this account could not be cancelled. Try again in a few minutes, or cancel the subscription in PayPal first.');
                }
            }
            $this->markCancelled((int) $s['id']);
            $this->audit->record(null, 'billing.cancelled', 'USER', $e->userId, $s['paypal_subscription_id']);
        }
        // If the member still approves an open checkout, the activation is cancelled when PayPal reports it (see apply()).
        $this->db->executeStatement(
            "update billing_subscriptions set status = 'EXPIRED', updated_at = now() where user_id = ? and status = 'APPROVAL_PENDING'", [$e->userId]);
    }

    /** @return array{items: list<array>, nextCursor: int|null} */
    public function adminList(int $before, int $limit, string $status): array
    {
        $rows = $this->db->fetchAllAssociative(
            "select s.id, s.user_id, u.username, s.plan_slug, s.paypal_env, s.paypal_subscription_id, s.status,
                    s.started_at, s.current_period_end, s.cancelled_at, s.created_at, p.currency,
                    coalesce((select sum(amount_cents) from billing_payments pay where pay.subscription_id = s.id), 0) as paid_cents
             from billing_subscriptions s join users u on u.id = s.user_id join billing_plans p on p.slug = s.plan_slug
             where s.id < :before and (:status = '' or s.status = :status)
             order by s.id desc limit :limit",
            ['before' => $before, 'status' => $status, 'limit' => $limit + 1],
        );
        $page = Cursor::page($rows, $limit);
        $page['items'] = array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'userId' => (int) $r['user_id'],
            'username' => $r['username'],
            'plan' => $r['plan_slug'],
            'env' => $r['paypal_env'],
            'paypalSubscriptionId' => $r['paypal_subscription_id'],
            'status' => $r['status'],
            'startedAt' => Time::iso($r['started_at']),
            'currentPeriodEnd' => Time::iso($r['current_period_end']),
            'cancelledAt' => Time::iso($r['cancelled_at']),
            'createdAt' => Time::iso($r['created_at']),
            'totalPaidCents' => (int) $r['paid_cents'],
            'currency' => $r['currency'],
        ], $page['items']);

        return $page;
    }

    /**
     * Creates the catalog product and the missing billing plans at PayPal for the current environment.
     *
     * @return list<string> what was done, for the console
     */
    public function setupCatalog(): array
    {
        $env = $this->paypal->env();
        $done = [];
        $product = $this->db->fetchOne('select paypal_product_id from billing_paypal_plans where paypal_env = ? limit 1', [$env]);
        foreach ($this->plans() as $plan) {
            if (null !== $plan['paypal_plan_id']) {
                $done[] = \sprintf('Plan %s exists in %s: %s', $plan['slug'], $env, $plan['paypal_plan_id']);
                continue;
            }
            if (false === $product) {
                $product = $this->paypal->createProduct('ecohax Premium', 'Monthly ecohax membership');
                $done[] = \sprintf('Created product in %s: %s', $env, $product);
            }
            $id = $this->paypal->createPlan($product, $plan['slug'], 'ecohax '.$plan['name'], (int) $plan['price_cents'], $plan['currency']);
            $this->db->executeStatement(
                'insert into billing_paypal_plans (plan_slug, paypal_env, paypal_product_id, paypal_plan_id) values (?, ?, ?, ?)',
                [$plan['slug'], $env, $product, $id],
            );
            $done[] = \sprintf('Created plan %s in %s: %s', $plan['slug'], $env, $id);
        }

        return $done;
    }

    /** Active plans with their PayPal plan id in the current environment (null until the setup command ran). */
    private function plans(): array
    {
        return $this->db->fetchAllAssociative(
            'select p.slug, p.name, p.price_cents, p.currency, p.billing_interval, pp.paypal_plan_id
             from billing_plans p left join billing_paypal_plans pp on pp.plan_slug = p.slug and pp.paypal_env = ?
             where p.active order by p.price_cents, p.slug',
            [$this->paypal->env()],
        );
    }

    private function refresh(int $userId): void
    {
        // Subscriptions that already run come first, so a new one is compared with their current state.
        $rows = $this->db->fetchAllAssociative(
            "select * from billing_subscriptions where user_id = ? and paypal_env = ? and status in ('APPROVAL_PENDING', 'ACTIVE', 'SUSPENDED')
             order by (status = 'APPROVAL_PENDING'), id desc limit 5 for update",
            [$userId, $this->paypal->env()],
        );
        try {
            foreach ($rows as $row) {
                $this->pull($row);
            }
        } catch (PayPalException $e) {
            throw $this->unavailable($e);
        }
    }

    private function refreshByPayPalId(string $paypalId): void
    {
        $row = $this->db->fetchAssociative('select * from billing_subscriptions where paypal_subscription_id = ? and paypal_env = ? for update', [$paypalId, $this->paypal->env()]);
        if (!$row) {
            $this->logger->info('PayPal event for a subscription that is not stored here', ['subscription' => $paypalId]);

            return;
        }
        $this->pull($row);
    }

    private function pull(array $row): void
    {
        $remote = $this->paypal->getSubscription($row['paypal_subscription_id']);
        if (null !== $remote) {
            $this->apply($row, $remote);
        } elseif ('APPROVAL_PENDING' !== $row['status']) {
            $this->logger->warning('PayPal does not know a stored subscription', ['subscription' => $row['paypal_subscription_id']]);

            return;
        }
        // PayPal drops a checkout that is not approved within hours.
        $this->db->executeStatement(
            "update billing_subscriptions set status = 'EXPIRED', updated_at = now()
             where id = :id and status = 'APPROVAL_PENDING' and (:gone or created_at < now() - interval '1 day')",
            ['id' => $row['id'], 'gone' => null === $remote], ['gone' => 'boolean'],
        );
    }

    private function recordSale(string $saleId, string $paypalId): void
    {
        if ('' === $saleId || '' === $paypalId) {
            return;
        }
        $row = $this->db->fetchAssociative('select * from billing_subscriptions where paypal_subscription_id = ? and paypal_env = ? for update', [$paypalId, $this->paypal->env()]);
        if (!$row) {
            $this->logger->info('PayPal payment for a subscription that is not stored here', ['subscription' => $paypalId]);

            return;
        }
        $remote = $this->paypal->getSubscription($paypalId);
        $sale = $this->paypal->getSale($saleId);
        if (null !== $sale) {
            if ('completed' !== strtolower((string) ($sale['state'] ?? '')) || $paypalId !== ($sale['billing_agreement_id'] ?? null)) {
                $this->logger->warning('PayPal sale does not match the subscription in the event', ['sale' => $saleId, 'subscription' => $paypalId]);

                return;
            }
            $amount = [$sale['amount']['total'] ?? null, $sale['amount']['currency'] ?? null, $sale['create_time'] ?? null];
        } else {
            $last = $remote['billing_info']['last_payment'] ?? [];
            $amount = [$last['amount']['value'] ?? null, $last['amount']['currency_code'] ?? null, $last['time'] ?? null];
        }
        if (is_numeric($amount[0]) && \is_string($amount[1])) {
            $this->db->executeStatement(
                'insert into billing_payments (subscription_id, paypal_sale_id, amount_cents, currency, paid_at) values (?, ?, ?, ?, ?)
                 on conflict (paypal_sale_id) do nothing',
                [$row['id'], $saleId, (int) round((float) $amount[0] * 100), $amount[1], self::ts($amount[2]) ?? self::ts('now')],
            );
        } else {
            $this->logger->warning('PayPal did not give the amount of a sale', ['sale' => $saleId, 'subscription' => $paypalId]);
        }
        if (null !== $remote) {
            $this->apply($row, $remote);
        }
    }

    /** Copies the state PayPal reports for a subscription into its row. */
    private function apply(array $row, array $remote): void
    {
        $paypalId = $row['paypal_subscription_id'];
        if ((string) ($remote['custom_id'] ?? '') !== (string) $row['user_id']) {
            $this->logger->warning('PayPal subscription is not marked with the member it is stored for', ['subscription' => $paypalId]);

            return;
        }
        $status = match ($remote['status'] ?? null) {
            'ACTIVE' => 'ACTIVE',
            'SUSPENDED' => 'SUSPENDED',
            'CANCELLED' => 'CANCELLED',
            'EXPIRED' => 'EXPIRED',
            default => 'APPROVAL_PENDING',
        };
        if ('ACTIVE' === $status) {
            $stop = match (true) {
                'ACTIVE' !== $this->db->fetchOne('select status from users where id = ?', [$row['user_id']]) => 'Account closed',
                (bool) $this->db->fetchOne("select 1 from billing_subscriptions where user_id = ? and paypal_env = ? and status = 'ACTIVE' and id <> ?",
                    [$row['user_id'], $row['paypal_env'], $row['id']]) => 'Duplicate subscription',
                default => null,
            };
            if (null !== $stop) {
                $this->logger->warning('Cancelling a PayPal subscription that must not run', ['subscription' => $paypalId, 'reason' => $stop]);
                $this->paypal->cancelSubscription($paypalId, $stop);
                $status = 'CANCELLED';
            }
        }
        $started = $row['started_at'] ?? ('APPROVAL_PENDING' === $status ? null : self::ts($remote['start_time'] ?? null) ?? self::ts('now'));
        $periodEnd = self::ts($remote['billing_info']['next_billing_time'] ?? null) ?? $row['current_period_end'];
        if (null === $periodEnd && 'ACTIVE' === $status) {
            // PayPal can report the activation a moment before the next billing time.
            $periodEnd = new \DateTimeImmutable($started)->modify('+1 month')->format(\DATE_ATOM);
        }
        $cancelledAt = 'CANCELLED' === $status ? $row['cancelled_at'] ?? self::ts($remote['status_update_time'] ?? null) ?? self::ts('now') : null;
        $plan = $this->db->fetchOne('select plan_slug from billing_paypal_plans where paypal_plan_id = ? and paypal_env = ?', [$remote['plan_id'] ?? '', $row['paypal_env']]);

        $this->db->executeStatement(
            'update billing_subscriptions set status = ?, plan_slug = ?, started_at = ?, current_period_end = ?, cancelled_at = ?, updated_at = now() where id = ?',
            [$status, false === $plan ? $row['plan_slug'] : $plan, $started, $periodEnd, $cancelledAt, $row['id']],
        );
    }

    private function markCancelled(int $id): void
    {
        $this->db->executeStatement(
            "update billing_subscriptions set status = 'CANCELLED', cancelled_at = coalesce(cancelled_at, now()),
                    current_period_end = coalesce(current_period_end, now()), updated_at = now() where id = ?", [$id]);
    }

    private function unavailable(PayPalException $e): ApiException
    {
        $this->logger->error('PayPal request failed', ['exception' => $e]);

        return new ApiException(502, 'paypal_unavailable', 'PayPal did not answer as expected. Try again in a few minutes.');
    }

    /** A timestamp from PayPal (ISO 8601) in a form PostgreSQL reads, or null when the value is missing or not a date. */
    private static function ts(mixed $value): ?string
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value)->format(\DATE_ATOM);
        } catch (\Exception) {
            return null;
        }
    }
}
