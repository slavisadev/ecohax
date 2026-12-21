<?php

namespace App\Tests\Billing;

use App\Billing\BillingService;
use App\Billing\PayPalClient;
use App\Identity\IdentityService;
use App\Shared\ApiException;
use App\Shared\AuditLog;
use Doctrine\DBAL\Connection;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Walks premium subscriptions through the HTTP endpoints with a fake PayPal.
 * Runs against the test database, inside a transaction that is rolled back after each test.
 */
final class BillingTest extends WebTestCase
{
    private const string WEBHOOK = '/api/v1/billing/paypal/webhook';

    private KernelBrowser $client;
    private Connection $db;
    private FakePayPal $paypal;

    protected function setUp(): void
    {
        $this->start();
    }

    protected function tearDown(): void
    {
        $this->stop();
        parent::tearDown();
    }

    /**
     * Boots the application with a fake PayPal behind the real client.
     * A test that needs other keys calls this again before it does anything else.
     */
    private function start(string $clientId = 'test-id', string $secret = 'test-secret', string $webhookId = 'WH-TEST'): void
    {
        $this->stop();
        // The session and XSRF cookies are Secure when COOKIE_SECURE=1, so the browser speaks https.
        $this->client = static::createClient([], ['HTTPS' => 'on', 'HTTP_HOST' => 'localhost']);
        $this->client->disableReboot();
        $this->db = static::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('select current_database()'), 'These tests write rows: they need the test database');
        $this->db->beginTransaction();
        $this->paypal = new FakePayPal();
        static::getContainer()->set(PayPalClient::class,
            new PayPalClient(new MockHttpClient($this->paypal), new ArrayAdapter(), 'sandbox', $clientId, $secret, $webhookId));
    }

    private function stop(): void
    {
        while (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        static::ensureKernelShutdown();
    }

    // ---- switched off ---------------------------------------------------------------------------

    public function testEverythingIsOffWithoutKeys(): void
    {
        $this->start('', '');
        $this->seedPlans();
        $this->signIn($this->player());

        self::assertSame(['enabled' => false, 'plans' => []], $this->getJson('/api/v1/billing/plans'));
        self::assertSame(['enabled' => false, 'premium' => false, 'subscription' => null], $this->getJson('/api/v1/me/billing'));
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('not_found', $this->json()['code']);
        $this->post('/api/v1/me/billing/sync', []);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->paypal->calls);
    }

    public function testKeysWithoutPlanIdsKeepItOff(): void
    {
        self::assertSame(['enabled' => false, 'plans' => []], $this->getJson('/api/v1/billing/plans'));

        // One plan without an id in the current environment is enough to stay off.
        $this->seedPlans();
        $this->db->executeStatement("delete from billing_paypal_plans where plan_slug = 'canopy'");
        self::assertFalse($this->getJson('/api/v1/billing/plans')['enabled']);
    }

    public function testPlansFromTheOtherEnvironmentDoNotCount(): void
    {
        $this->seedPlans('live');

        self::assertFalse($this->getJson('/api/v1/billing/plans')['enabled']);
    }

    // ---- setup command --------------------------------------------------------------------------

    public function testSetupCommandCreatesTheCatalogOnceAndEnablesPayments(): void
    {
        $command = new CommandTester(new Application(static::$kernel)->find('app:billing:paypal-setup'));

        self::assertSame(0, $command->execute(['--webhook-url' => 'https://ecohax.example/api/v1/billing/paypal/webhook']));
        self::assertStringContainsString('PayPal environment: sandbox', $command->getDisplay());
        self::assertStringContainsString('Webhook id for https://ecohax.example/api/v1/billing/paypal/webhook: WH-', $command->getDisplay());
        self::assertStringContainsString('Payments are enabled.', $command->getDisplay());
        self::assertStringContainsString('PayPal sends members back to http://localhost/premium (from PUBLIC_URL).', $command->getDisplay());
        self::assertStringNotContainsString('test-secret', $command->getDisplay());
        self::assertSame(1, $this->paypal->count('POST /v1/catalogs/products'));
        self::assertSame(3, $this->paypal->count('POST /v1/billing/plans'));
        self::assertSame(1, $this->paypal->count('POST /v1/notifications/webhooks'));

        self::assertSame(0, $command->execute(['--webhook-url' => 'https://ecohax.example/api/v1/billing/paypal/webhook']));
        self::assertSame(1, $this->paypal->count('POST /v1/catalogs/products'), 'A second run creates nothing');
        self::assertSame(3, $this->paypal->count('POST /v1/billing/plans'));
        self::assertSame(1, $this->paypal->count('POST /v1/notifications/webhooks'));

        self::assertSame([
            'enabled' => true,
            'plans' => [
                ['slug' => 'sprout', 'name' => 'Sprout', 'priceCents' => 300, 'currency' => 'USD', 'interval' => 'month'],
                ['slug' => 'grove', 'name' => 'Grove', 'priceCents' => 500, 'currency' => 'USD', 'interval' => 'month'],
                ['slug' => 'canopy', 'name' => 'Canopy', 'priceCents' => 1000, 'currency' => 'USD', 'interval' => 'month'],
            ],
        ], $this->getJson('/api/v1/billing/plans'));
    }

    public function testSetupCommandFailsWithoutKeys(): void
    {
        $this->start('', '');
        $command = new CommandTester(new Application(static::$kernel)->find('app:billing:paypal-setup'));

        self::assertSame(1, $command->execute([]));
        self::assertSame([], $this->paypal->calls);
    }

    public function testEachEnvironmentGetsItsOwnPlanIds(): void
    {
        $sandbox = $this->billing('sandbox', new FakePayPal());
        $liveApi = new FakePayPal('https://api-m.paypal.com');
        $live = $this->billing('live', $liveApi);

        $sandbox->setupCatalog();
        self::assertTrue($sandbox->enabled());
        self::assertFalse($live->enabled(), 'Sandbox plan ids do not enable the live environment');

        $live->setupCatalog();
        $live->setupCatalog();
        self::assertTrue($live->enabled());
        self::assertSame(1, $liveApi->count('POST /v1/catalogs/products'));
        self::assertSame(3, $liveApi->count('POST /v1/billing/plans'));
        self::assertSame(['live' => 3, 'sandbox' => 3], $this->db->fetchAllKeyValue(
            'select paypal_env, count(*) from billing_paypal_plans group by paypal_env order by paypal_env'));
    }

    // ---- subscribing ----------------------------------------------------------------------------

    public function testSubscribeReturnsTheApprovalPageAndStoresAPendingRow(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());

        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['approveUrl' => 'https://www.sandbox.paypal.com/webapps/billing/subscriptions?ba_token=BA-1'], $this->json());

        self::assertSame('P-GROVE', $this->paypal->created[0]['plan_id']);
        self::assertSame((string) $player, $this->paypal->created[0]['custom_id']);
        self::assertSame('http://localhost/premium?paypal=return', $this->paypal->created[0]['application_context']['return_url']);
        self::assertSame('http://localhost/premium?paypal=cancel', $this->paypal->created[0]['application_context']['cancel_url']);
        self::assertSame(
            ['plan_slug' => 'grove', 'paypal_env' => 'sandbox', 'paypal_subscription_id' => 'I-1', 'status' => 'APPROVAL_PENDING'],
            $this->db->fetchAssociative('select plan_slug, paypal_env, paypal_subscription_id, status from billing_subscriptions where user_id = ?', [$player]),
        );
        // Nothing is paid yet.
        self::assertSame(['enabled' => true, 'premium' => false, 'subscription' => null], $this->getJson('/api/v1/me/billing'));
        self::assertFalse($this->getJson('/api/v1/me/profile')['premium']);
    }

    public function testSubscribeNeedsASessionTheCsrfHeaderAndAKnownPlan(): void
    {
        $this->seedPlans();
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        self::assertResponseStatusCodeSame(401);

        $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove'], csrf: false);
        self::assertResponseStatusCodeSame(403);
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'forest']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('unknown_plan', $this->json()['code']);
        self::assertSame(0, $this->paypal->count('POST /v1/billing/subscriptions'));
    }

    public function testSubscribeAnswers502AndStoresNothingWhenPayPalIsDown(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->paypal->unreachable = true;

        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        self::assertResponseStatusCodeSame(502);
        self::assertSame('paypal_unavailable', $this->json()['code']);
        self::assertSame(0, $this->rows($player));
    }

    public function testSyncActivatesAndASecondSubscribeIsRefused(): void
    {
        $this->seedPlans();
        $player = $this->signIn($name = $this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'canopy']);
        $this->paypal->approve('I-1');

        $this->post('/api/v1/me/billing/sync', []);
        self::assertResponseIsSuccessful();
        $view = $this->json();
        self::assertTrue($view['premium']);
        self::assertSame('canopy', $view['subscription']['plan']);
        self::assertSame('Canopy', $view['subscription']['planName']);
        self::assertSame(1000, $view['subscription']['priceCents']);
        self::assertSame('ACTIVE', $view['subscription']['status']);
        self::assertFalse($view['subscription']['cancelled']);
        self::assertNotNull($view['subscription']['startedAt']);
        self::assertGreaterThan(time() + 27 * 86400, strtotime($view['subscription']['currentPeriodEnd']));

        self::assertTrue($this->getJson('/api/v1/me/profile')['premium']);
        self::assertTrue($this->getJson('/api/v1/users/'.$name)['premium']);

        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'sprout']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('already_subscribed', $this->json()['code']);
        self::assertSame(1, $this->paypal->count('POST /v1/billing/subscriptions'));
        self::assertSame(1, $this->rows($player));
    }

    public function testSecondSubscribeSeesACheckoutThatWasApprovedAMomentAgo(): void
    {
        $this->seedPlans();
        $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->paypal->approve('I-1');

        // No sync and no webhook arrived yet.
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        self::assertResponseStatusCodeSame(409);
    }

    public function testTwoApprovedCheckoutsLeaveOneRunning(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        self::assertResponseStatusCodeSame(201);
        $this->paypal->approve('I-1');
        $this->paypal->approve('I-2');

        $this->post('/api/v1/me/billing/sync', []);
        self::assertTrue($this->json()['premium']);
        self::assertSame(['I-1' => 'CANCELLED', 'I-2' => 'ACTIVE'], $this->db->fetchAllKeyValue(
            'select paypal_subscription_id, status from billing_subscriptions where user_id = ? order by id', [$player]));
        self::assertSame([['id' => 'I-1', 'reason' => 'Duplicate subscription']], $this->paypal->cancelled);
    }

    public function testSubscriptionMarkedForAnotherMemberIsNotTrusted(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->paypal->approve('I-1');
        $this->paypal->subscriptions['I-1']['custom_id'] = '1';

        $this->post('/api/v1/me/billing/sync', []);
        self::assertFalse($this->json()['premium']);
        self::assertSame('APPROVAL_PENDING', $this->stateOf($player));
    }

    public function testCheckoutThatPayPalDroppedExpires(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->paypal->subscriptions = [];

        $this->post('/api/v1/me/billing/sync', []);
        self::assertSame('EXPIRED', $this->stateOf($player));
    }

    // ---- premium rule ---------------------------------------------------------------------------

    public function testPremiumFollowsStatusAndPaidPeriod(): void
    {
        $billing = static::getContainer()->get(BillingService::class);
        $cases = [
            ['ACTIVE', '+10 days', 'sandbox', true],
            ['ACTIVE', null, 'sandbox', true],
            ['CANCELLED', '+10 days', 'sandbox', true],
            ['CANCELLED', '-1 minute', 'sandbox', false],
            ['SUSPENDED', '+10 days', 'sandbox', true],
            ['SUSPENDED', '-1 minute', 'sandbox', false],
            ['EXPIRED', '+10 days', 'sandbox', false],
            ['APPROVAL_PENDING', null, 'sandbox', false],
            // The API runs on sandbox keys here, so a live subscription does not count.
            ['ACTIVE', '+10 days', 'live', false],
        ];
        foreach ($cases as [$status, $periodEnd, $env, $premium]) {
            $name = $this->player();
            $player = $this->idOf($name);
            $this->subscription($player, $status, $periodEnd, $env);

            self::assertSame($premium, $billing->isPremium($player), "$status, period end $periodEnd, $env");
            self::assertSame($premium, $this->getJson('/api/v1/users/'.$name)['premium']);
        }
    }

    // ---- cancelling -----------------------------------------------------------------------------

    public function testCancelStopsPayPalAndKeepsPremiumUntilThePaidPeriodEnds(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->post('/api/v1/me/billing/cancel', []);
        self::assertResponseStatusCodeSame(404);

        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->paypal->approve('I-1', '+12 days');
        $this->post('/api/v1/me/billing/sync', []);

        $this->post('/api/v1/me/billing/cancel', []);
        self::assertResponseIsSuccessful();
        $view = $this->json();
        self::assertTrue($view['premium']);
        self::assertSame('CANCELLED', $view['subscription']['status']);
        self::assertTrue($view['subscription']['cancelled']);
        self::assertSame([['id' => 'I-1', 'reason' => 'Cancelled by the member']], $this->paypal->cancelled);
        self::assertSame(1, (int) $this->db->fetchOne("select count(*) from audit_events where action = 'billing.cancelled' and target_id = ?", [$player]));

        // The paid period is over.
        $this->db->executeStatement("update billing_subscriptions set current_period_end = now() - interval '1 minute' where user_id = ?", [$player]);
        self::assertFalse($this->getJson('/api/v1/me/billing')['premium']);
        self::assertFalse($this->getJson('/api/v1/me/profile')['premium']);

        // Nothing is left to cancel, and a new subscription can start.
        $this->post('/api/v1/me/billing/cancel', []);
        self::assertResponseStatusCodeSame(404);
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'sprout']);
        self::assertResponseStatusCodeSame(201);
    }

    public function testCancelKeepsTheSubscriptionWhenPayPalFails(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->paypal->approve('I-1');
        $this->post('/api/v1/me/billing/sync', []);
        $this->paypal->cancelFails = true;

        $this->post('/api/v1/me/billing/cancel', []);
        self::assertResponseStatusCodeSame(502);
        self::assertSame('ACTIVE', $this->stateOf($player));
    }

    // ---- webhook --------------------------------------------------------------------------------

    public function testWebhookIsRefusedWithoutAWebhookId(): void
    {
        $this->start(webhookId: '');

        $this->webhook(self::event('WH-EV-1', 'BILLING.SUBSCRIPTION.ACTIVATED', ['id' => 'I-1']));
        self::assertResponseStatusCodeSame(400);
        self::assertSame('webhook_not_configured', $this->json()['code']);
        self::assertSame([], $this->paypal->calls);
    }

    public function testWebhookWithAFailedSignatureCheckChangesNothing(): void
    {
        $player = $this->idOf($this->player());
        $this->subscription($player, 'APPROVAL_PENDING', null, 'sandbox', 'I-9');
        $this->paypal->subscriptions['I-9'] = ['id' => 'I-9', 'status' => 'ACTIVE', 'custom_id' => (string) $player, 'plan_id' => 'P-GROVE'];
        $this->paypal->verification = 'FAILURE';

        $this->webhook(self::event('WH-EV-1', 'BILLING.SUBSCRIPTION.ACTIVATED', ['id' => 'I-9']));
        self::assertResponseStatusCodeSame(400);
        self::assertSame('bad_signature', $this->json()['code']);
        self::assertSame('APPROVAL_PENDING', $this->stateOf($player));
        self::assertSame(0, (int) $this->db->fetchOne('select count(*) from billing_webhook_events'));
        self::assertSame(0, $this->paypal->count('GET /v1/billing/subscriptions/I-9'));
    }

    public function testWebhookWithoutTheSignatureHeadersIsRefusedBeforePayPalIsAsked(): void
    {
        $this->client->request('POST', self::WEBHOOK, server: ['CONTENT_TYPE' => 'application/json'],
            content: self::event('WH-EV-1', 'BILLING.SUBSCRIPTION.ACTIVATED', ['id' => 'I-1']));
        self::assertResponseStatusCodeSame(400);
        self::assertSame('malformed_request', $this->json()['code']);

        $this->webhook('not json');
        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->paypal->calls);
    }

    public function testWebhookActivatesWithoutSessionOrCsrfAndAReplayIsIgnored(): void
    {
        $this->seedPlans();
        $name = $this->player();
        $player = $this->idOf($name);
        $this->subscription($player, 'APPROVAL_PENDING', null, 'sandbox', 'I-9');
        $this->paypal->subscriptions['I-9'] = ['id' => 'I-9', 'status' => 'APPROVAL_PENDING', 'custom_id' => (string) $player, 'plan_id' => 'P-GROVE'];
        $this->paypal->approve('I-9');
        // The status in the event body is not the one PayPal reports: the stored state must come from PayPal.
        $raw = '{"id": "WH-EV-1",  "event_type":"BILLING.SUBSCRIPTION.ACTIVATED","summary":"café \/ x","resource":{"id":"I-9","status":"EXPIRED"}}';

        $this->webhook($raw);
        self::assertResponseIsSuccessful();
        self::assertSame(['received' => true], $this->json());
        self::assertNull($this->client->getCookieJar()->get('XSRF-TOKEN'), 'PayPal gets no cookie');
        self::assertSame('ACTIVE', $this->stateOf($player));
        self::assertTrue($this->getJson('/api/v1/users/'.$name)['premium']);

        // PayPal checked the bytes that arrived, with the transmission headers and the configured webhook id.
        self::assertStringContainsString(',"webhook_event":'.$raw.'}', $this->paypal->verifyBody);
        $sent = json_decode($this->paypal->verifyBody, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('WH-TEST', $sent['webhook_id']);
        self::assertSame('transmission-1', $sent['transmission_id']);
        self::assertSame('signature', $sent['transmission_sig']);
        self::assertSame('SHA256withRSA', $sent['auth_algo']);
        self::assertSame('https://api.sandbox.paypal.com/v1/notifications/certs/CERT-1', $sent['cert_url']);

        // PayPal sends the same event again, after the subscription changed there.
        $this->paypal->subscriptions['I-9']['status'] = 'SUSPENDED';
        $this->webhook($raw);
        self::assertResponseIsSuccessful();
        self::assertSame('ACTIVE', $this->stateOf($player), 'A replayed event is not handled twice');
        self::assertSame(1, $this->paypal->count('GET /v1/billing/subscriptions/I-9'));
        self::assertSame(1, (int) $this->db->fetchOne('select count(*) from billing_webhook_events'));

        // A new event brings the change.
        $this->webhook(self::event('WH-EV-2', 'BILLING.SUBSCRIPTION.SUSPENDED', ['id' => 'I-9']));
        self::assertSame('SUSPENDED', $this->stateOf($player));
    }

    public function testWebhookForAnUnknownSubscriptionIsAccepted(): void
    {
        $this->webhook(self::event('WH-EV-1', 'BILLING.SUBSCRIPTION.CANCELLED', ['id' => 'I-NOBODY']));
        self::assertResponseIsSuccessful();
        $this->webhook(self::event('WH-EV-2', 'PAYMENT.SALE.COMPLETED', ['id' => 'SALE-1', 'billing_agreement_id' => 'I-NOBODY']));
        self::assertResponseIsSuccessful();
        $this->webhook(self::event('WH-EV-3', 'CUSTOMER.DISPUTE.CREATED', ['id' => 'PP-D-1']));
        self::assertResponseIsSuccessful();
        self::assertSame(0, (int) $this->db->fetchOne('select count(*) from billing_payments'));
    }

    public function testWebhookAnswers502WhenPayPalFailsSoTheEventComesAgain(): void
    {
        $player = $this->idOf($this->player());
        $this->subscription($player, 'ACTIVE', '+10 days', 'sandbox', 'I-9');
        $this->paypal->unreachable = true;

        $this->webhook(self::event('WH-EV-1', 'BILLING.SUBSCRIPTION.CANCELLED', ['id' => 'I-9']));
        self::assertResponseStatusCodeSame(502);
        self::assertSame(0, (int) $this->db->fetchOne('select count(*) from billing_webhook_events'), 'The event is not marked as handled');
    }

    public function testCancellationInPayPalArrivesThroughTheWebhook(): void
    {
        $name = $this->player();
        $player = $this->idOf($name);
        $this->subscription($player, 'ACTIVE', '+10 days', 'sandbox', 'I-9');
        $this->paypal->subscriptions['I-9'] = ['id' => 'I-9', 'status' => 'CANCELLED', 'custom_id' => (string) $player, 'plan_id' => 'P-GROVE',
            'status_update_time' => gmdate('Y-m-d\TH:i:s\Z')];

        $this->webhook(self::event('WH-EV-1', 'BILLING.SUBSCRIPTION.CANCELLED', ['id' => 'I-9']));
        self::assertResponseIsSuccessful();
        self::assertSame('CANCELLED', $this->stateOf($player));
        self::assertTrue($this->getJson('/api/v1/users/'.$name)['premium'], 'The paid period still runs');
    }

    public function testCompletedSaleIsRecordedOnce(): void
    {
        $this->seedPlans();
        $player = $this->idOf($this->player());
        $this->subscription($player, 'ACTIVE', '+1 day', 'sandbox', 'I-9');
        $this->paypal->subscriptions['I-9'] = ['id' => 'I-9', 'status' => 'APPROVAL_PENDING', 'custom_id' => (string) $player, 'plan_id' => 'P-GROVE'];
        $this->paypal->approve('I-9', '+31 days');
        $this->paypal->sales['SALE-1'] = ['id' => 'SALE-1', 'state' => 'completed', 'billing_agreement_id' => 'I-9',
            'amount' => ['total' => '5.00', 'currency' => 'USD'], 'create_time' => '2026-12-01T10:00:00Z'];

        // The amount in the event body is not used.
        $this->webhook(self::event('WH-EV-1', 'PAYMENT.SALE.COMPLETED', ['id' => 'SALE-1', 'billing_agreement_id' => 'I-9', 'amount' => ['total' => '0.01', 'currency' => 'USD']]));
        self::assertResponseIsSuccessful();
        $this->webhook(self::event('WH-EV-1', 'PAYMENT.SALE.COMPLETED', ['id' => 'SALE-1', 'billing_agreement_id' => 'I-9']));
        $this->webhook(self::event('WH-EV-2', 'PAYMENT.SALE.COMPLETED', ['id' => 'SALE-1', 'billing_agreement_id' => 'I-9']));
        self::assertResponseIsSuccessful();

        self::assertSame(
            [['paypal_sale_id' => 'SALE-1', 'amount_cents' => 500, 'currency' => 'USD', 'paid' => '2026-12-01']],
            $this->db->fetchAllAssociative("select paypal_sale_id, amount_cents, currency, to_char(paid_at at time zone 'UTC', 'YYYY-MM-DD') as paid from billing_payments"),
        );
        // The renewal moved the paid period on.
        self::assertGreaterThan(time() + 29 * 86400, strtotime((string) $this->db->fetchOne('select current_period_end from billing_subscriptions where user_id = ?', [$player])));
    }

    public function testSaleOfAnotherSubscriptionIsNotRecorded(): void
    {
        $player = $this->idOf($this->player());
        $this->subscription($player, 'ACTIVE', '+1 day', 'sandbox', 'I-9');
        $this->paypal->sales['SALE-1'] = ['id' => 'SALE-1', 'state' => 'completed', 'billing_agreement_id' => 'I-OTHER', 'amount' => ['total' => '5.00', 'currency' => 'USD']];
        $this->paypal->sales['SALE-2'] = ['id' => 'SALE-2', 'state' => 'pending', 'billing_agreement_id' => 'I-9', 'amount' => ['total' => '5.00', 'currency' => 'USD']];

        $this->webhook(self::event('WH-EV-1', 'PAYMENT.SALE.COMPLETED', ['id' => 'SALE-1', 'billing_agreement_id' => 'I-9']));
        $this->webhook(self::event('WH-EV-2', 'PAYMENT.SALE.COMPLETED', ['id' => 'SALE-2', 'billing_agreement_id' => 'I-9']));
        self::assertResponseIsSuccessful();
        self::assertSame(0, (int) $this->db->fetchOne('select count(*) from billing_payments'));
    }

    public function testSaleThatPayPalDoesNotServeFallsBackToTheLastPaymentOfTheSubscription(): void
    {
        $player = $this->idOf($this->player());
        $this->subscription($player, 'ACTIVE', '+1 day', 'sandbox', 'I-9');
        $this->paypal->subscriptions['I-9'] = ['id' => 'I-9', 'status' => 'ACTIVE', 'custom_id' => (string) $player, 'plan_id' => 'P-GROVE',
            'billing_info' => ['last_payment' => ['amount' => ['value' => '10.00', 'currency_code' => 'USD'], 'time' => '2026-12-02T10:00:00Z']]];

        $this->webhook(self::event('WH-EV-1', 'PAYMENT.SALE.COMPLETED', ['id' => 'SALE-7', 'billing_agreement_id' => 'I-9']));
        self::assertResponseIsSuccessful();
        self::assertSame(1000, (int) $this->db->fetchOne("select amount_cents from billing_payments where paypal_sale_id = 'SALE-7'"));
    }

    // ---- closing an account ---------------------------------------------------------------------

    public function testDeletingTheAccountCancelsAtPayPalFirst(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->paypal->approve('I-1');
        $this->post('/api/v1/me/billing/sync', []);

        $this->client->request('DELETE', '/api/v1/me', server: $this->jsonHeaders(), content: json_encode(['password' => 'not-a-real-password']));
        self::assertResponseStatusCodeSame(204);
        self::assertSame([['id' => 'I-1', 'reason' => 'Account closed']], $this->paypal->cancelled);
        self::assertSame('CANCELLED', $this->stateOf($player));
        self::assertSame('DELETED', $this->db->fetchOne('select status from users where id = ?', [$player]));
    }

    public function testDeletingTheAccountIsRefusedWhenPayPalFails(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->paypal->approve('I-1');
        $this->post('/api/v1/me/billing/sync', []);
        $this->paypal->cancelFails = true;

        $this->client->request('DELETE', '/api/v1/me', server: $this->jsonHeaders(), content: json_encode(['password' => 'not-a-real-password']));
        self::assertResponseStatusCodeSame(409);
        self::assertSame('subscription_cancel_failed', $this->json()['code']);
        self::assertSame('ACTIVE', $this->db->fetchOne('select status from users where id = ?', [$player]));
        self::assertSame('ACTIVE', $this->stateOf($player));
        self::assertTrue($this->getJson('/api/v1/me/profile')['premium'], 'The member is still signed in');

        $this->paypal->cancelFails = false;
        $this->paypal->unreachable = true;
        $this->client->request('DELETE', '/api/v1/me', server: $this->jsonHeaders(), content: json_encode(['password' => 'not-a-real-password']));
        self::assertResponseStatusCodeSame(409);
        self::assertSame('ACTIVE', $this->db->fetchOne('select status from users where id = ?', [$player]));
    }

    public function testDeletingAnAccountWithoutASubscriptionDoesNotCallPayPal(): void
    {
        $player = $this->signIn($this->player());
        $this->paypal->unreachable = true;

        $this->client->request('DELETE', '/api/v1/me', server: $this->jsonHeaders(), content: json_encode(['password' => 'not-a-real-password']));
        self::assertResponseStatusCodeSame(204);
        self::assertSame('DELETED', $this->db->fetchOne('select status from users where id = ?', [$player]));
        self::assertSame([], $this->paypal->calls);
    }

    public function testSuspensionCancelsAtPayPalAndIsRefusedWhenPayPalFails(): void
    {
        $identity = static::getContainer()->get(IdentityService::class);
        $player = $this->idOf($this->player());
        $this->subscription($player, 'ACTIVE', '+10 days', 'sandbox', 'I-9');
        $this->paypal->subscriptions['I-9'] = ['id' => 'I-9', 'status' => 'ACTIVE', 'custom_id' => (string) $player, 'plan_id' => 'P-GROVE'];

        $this->paypal->cancelFails = true;
        try {
            $identity->setStatus($player, 'SUSPENDED', null, 'test');
            self::fail('The suspension went through although PayPal kept the subscription');
        } catch (ApiException $e) {
            self::assertSame(409, $e->status);
            self::assertSame('subscription_cancel_failed', $e->errorCode);
        }
        self::assertSame('ACTIVE', $this->db->fetchOne('select status from users where id = ?', [$player]));

        $this->paypal->cancelFails = false;
        $identity->setStatus($player, 'SUSPENDED', null, 'test');
        self::assertSame('SUSPENDED', $this->db->fetchOne('select status from users where id = ?', [$player]));
        self::assertSame('CANCELLED', $this->stateOf($player));
        self::assertSame([['id' => 'I-9', 'reason' => 'Account closed']], $this->paypal->cancelled);

        // Lifting the suspension has nothing to cancel.
        $identity->setStatus($player, 'ACTIVE', null, 'test');
        self::assertCount(1, $this->paypal->cancelled);
    }

    public function testCheckoutApprovedAfterTheAccountClosedIsCancelled(): void
    {
        $this->seedPlans();
        $player = $this->signIn($this->player());
        $this->post('/api/v1/me/billing/subscriptions', ['plan' => 'grove']);
        $this->client->request('DELETE', '/api/v1/me', server: $this->jsonHeaders(), content: json_encode(['password' => 'not-a-real-password']));
        self::assertResponseStatusCodeSame(204);
        self::assertSame('EXPIRED', $this->stateOf($player));

        // The PayPal page was still open in another tab.
        $this->paypal->approve('I-1');
        $this->webhook(self::event('WH-EV-1', 'BILLING.SUBSCRIPTION.ACTIVATED', ['id' => 'I-1']));
        self::assertResponseIsSuccessful();
        self::assertSame([['id' => 'I-1', 'reason' => 'Account closed']], $this->paypal->cancelled);
        self::assertSame('CANCELLED', $this->stateOf($player));
    }

    // ---- admin ----------------------------------------------------------------------------------

    public function testAdminListIsForAdminsAndShowsWhatWasPaid(): void
    {
        $name = $this->player();
        $player = $this->idOf($name);
        $id = $this->subscription($player, 'ACTIVE', '+10 days', 'sandbox', 'I-9');
        $this->subscription($this->idOf($this->player()), 'CANCELLED', '-1 day', 'sandbox', 'I-8');
        $this->db->executeStatement("insert into billing_payments (subscription_id, paypal_sale_id, amount_cents, currency, paid_at) values (?, 'S-1', 500, 'USD', now()), (?, 'S-2', 500, 'USD', now())", [$id, $id]);

        $this->client->request('GET', '/api/v1/admin/billing/subscriptions');
        self::assertResponseStatusCodeSame(401);
        $this->signIn($name);
        $this->client->request('GET', '/api/v1/admin/billing/subscriptions');
        self::assertResponseStatusCodeSame(403);

        $admin = $this->player();
        $this->db->executeStatement("update users set role = 'ADMIN' where username = ?", [$admin]);
        $this->signIn($admin);
        $list = $this->getJson('/api/v1/admin/billing/subscriptions?status=ACTIVE&limit=1');
        self::assertCount(1, $list['items']);
        $row = $list['items'][0];
        self::assertSame([$id, $player, $name, 'grove', 'sandbox', 'I-9', 'ACTIVE', 1000, 'USD'],
            [$row['id'], $row['userId'], $row['username'], $row['plan'], $row['env'], $row['paypalSubscriptionId'], $row['status'], $row['totalPaidCents'], $row['currency']]);
        self::assertNotNull($row['currentPeriodEnd']);

        $all = $this->getJson('/api/v1/admin/billing/subscriptions?limit=1');
        self::assertSame('I-8', $all['items'][0]['paypalSubscriptionId']);
        self::assertNotNull($all['nextCursor']);
        self::assertSame('I-9', $this->getJson('/api/v1/admin/billing/subscriptions?limit=1&before='.$all['nextCursor'])['items'][0]['paypalSubscriptionId']);
    }

    // ---- helpers --------------------------------------------------------------------------------

    /** A billing service of its own, for one PayPal environment. */
    private function billing(string $env, FakePayPal $api): BillingService
    {
        return new BillingService($this->db, new PayPalClient(new MockHttpClient($api), new ArrayAdapter(), $env, 'test-id', 'test-secret', 'WH-TEST'),
            static::getContainer()->get(AuditLog::class), new NullLogger(), 'https://localhost');
    }

    /** What the setup command stores, without the calls. */
    private function seedPlans(string $env = 'sandbox'): void
    {
        foreach (['sprout', 'grove', 'canopy'] as $slug) {
            $this->db->executeStatement('insert into billing_paypal_plans (plan_slug, paypal_env, paypal_product_id, paypal_plan_id) values (?, ?, ?, ?)',
                [$slug, $env, 'PROD-T', ('live' === $env ? 'PL-' : 'P-').strtoupper($slug)]);
        }
    }

    /** A stored subscription on the Grove plan. Returns its id. */
    private function subscription(int $userId, string $status, ?string $periodEnd, string $env = 'sandbox', ?string $paypalId = null): int
    {
        return (int) $this->db->fetchOne(
            'insert into billing_subscriptions (user_id, plan_slug, paypal_env, paypal_subscription_id, status, started_at, current_period_end, cancelled_at)
             values (:user, \'grove\', :env, :paypal, :status, case when :status = \'APPROVAL_PENDING\' then null else now() - interval \'20 days\' end,
                     :end, case when :status = \'CANCELLED\' then now() end) returning id',
            ['user' => $userId, 'env' => $env, 'paypal' => $paypalId ?? 'I-'.bin2hex(random_bytes(6)), 'status' => $status,
                'end' => null === $periodEnd ? null : gmdate('Y-m-d H:i:sP', strtotime($periodEnd))],
        );
    }

    private function webhook(string $rawEvent): void
    {
        $this->client->request('POST', self::WEBHOOK, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA',
            'HTTP_PAYPAL_CERT_URL' => 'https://api.sandbox.paypal.com/v1/notifications/certs/CERT-1',
            'HTTP_PAYPAL_TRANSMISSION_ID' => 'transmission-1',
            'HTTP_PAYPAL_TRANSMISSION_SIG' => 'signature',
            'HTTP_PAYPAL_TRANSMISSION_TIME' => '2026-12-21T10:00:00Z',
        ], content: $rawEvent);
    }

    private static function event(string $id, string $type, array $resource): string
    {
        return json_encode(['id' => $id, 'event_type' => $type, 'resource' => $resource], \JSON_THROW_ON_ERROR);
    }

    /** Registers a throwaway member. Returns the username. */
    private function player(): string
    {
        $name = 'b'.bin2hex(random_bytes(6));
        static::getContainer()->get(IdentityService::class)->register($name.'@example.invalid', $name, 'not-a-real-password', null, 'UTC');

        return $name;
    }

    private function idOf(string $username): int
    {
        return (int) $this->db->fetchOne('select id from users where username = ?', [$username]);
    }

    /** Signs the browser in. Returns the member's id. */
    private function signIn(string $username): int
    {
        $this->post('/api/v1/auth/login', ['login' => $username, 'password' => 'not-a-real-password']);
        self::assertResponseIsSuccessful();

        return $this->idOf($username);
    }

    private function stateOf(int $userId): string
    {
        return (string) $this->db->fetchOne('select status from billing_subscriptions where user_id = ? order by id desc limit 1', [$userId]);
    }

    private function rows(int $userId): int
    {
        return (int) $this->db->fetchOne('select count(*) from billing_subscriptions where user_id = ?', [$userId]);
    }

    private function getJson(string $path): array
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    private function post(string $path, array $body, bool $csrf = true): void
    {
        $this->client->request('POST', $path, server: $this->jsonHeaders($csrf), content: json_encode($body, \JSON_FORCE_OBJECT));
    }

    private function jsonHeaders(bool $csrf = true): array
    {
        if (null === $this->client->getCookieJar()->get('XSRF-TOKEN')) {
            $this->client->request('GET', '/api/v1/billing/plans');
        }
        $token = $this->client->getCookieJar()->get('XSRF-TOKEN')->getValue();

        return ['CONTENT_TYPE' => 'application/json'] + ($csrf ? ['HTTP_X_XSRF_TOKEN' => $token] : []);
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
