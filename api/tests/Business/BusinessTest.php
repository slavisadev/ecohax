<?php

namespace App\Tests\Business;

use App\Identity\IdentityService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The company offer through its HTTP endpoints: the switch, the pilot request form, the funnel counter
 * and the staff views. Runs against the test database, inside a transaction that is rolled back after each test.
 */
final class BusinessTest extends WebTestCase
{
    private const array ENV = ['BUSINESS_PAGES', 'BUSINESS_PILOT_PRICE_EUR', 'RATE_LIMIT_ENABLED'];
    private const string BROWSER = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';

    private KernelBrowser $client;
    private Connection $db;
    private string $ip;
    /** @var array<string, string|null> */
    private array $envBefore = [];

    protected function setUp(): void
    {
        foreach (self::ENV as $name) {
            $this->envBefore[$name] = $_ENV[$name] ?? null;
        }
        $this->boot();
    }

    protected function tearDown(): void
    {
        $this->db->rollBack();
        foreach ($this->envBefore as $name => $value) {
            if (null === $value) {
                unset($_ENV[$name], $_SERVER[$name]);
            } else {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
        }
        parent::tearDown();
    }

    public function testClosedWithoutTheSwitch(): void
    {
        $this->reboot(['BUSINESS_PAGES' => '0']);

        self::assertSame(['enabled' => false], $this->getJson('/api/v1/business/config'));
        $this->post('/api/v1/business/pilot-requests', self::request());
        self::assertResponseStatusCodeSame(404);
        $this->post('/api/v1/business/events', ['event' => 'business_view']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([0, 0], [$this->rows('business_pilot_requests'), $this->rows('business_funnel_events')]);
    }

    public function testConfigCarriesTheOfferAndItsPrice(): void
    {
        self::assertSame(['enabled' => true, 'pilot' => ['price' => 490, 'currency' => 'EUR', 'days' => 30, 'seats' => 50]], $this->getJson('/api/v1/business/config'));

        $this->reboot(['BUSINESS_PILOT_PRICE_EUR' => '590']);
        self::assertSame(590, $this->getJson('/api/v1/business/config')['pilot']['price']);
    }

    public function testRequestNeedsTheCsrfHeader(): void
    {
        $this->post('/api/v1/business/pilot-requests', self::request(), csrf: false);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->rows('business_pilot_requests'));
    }

    public function testRequestIsValidatedBeforeAnythingIsSaved(): void
    {
        $this->post('/api/v1/business/pilot-requests', ['name' => ' ', 'email' => 'not-an-address', 'company' => '', 'teamSize' => 1, 'preferredStart' => 'soon', 'requestKey' => 'x']);
        self::assertResponseStatusCodeSame(400);
        $problem = $this->json();
        self::assertSame('validation_failed', $problem['code']);
        self::assertSame(['company', 'email', 'name', 'preferredStart', 'requestKey', 'teamSize'], self::sorted(array_keys($problem['fields'])));
        // The answer names the fields, never what was typed into them.
        self::assertStringNotContainsString('not-an-address', (string) $this->client->getResponse()->getContent());

        $this->post('/api/v1/business/pilot-requests', self::request(['preferredStart' => '2020-01-01']));
        self::assertResponseStatusCodeSame(400);
        self::assertSame('The start date is in the past', $this->json()['detail']);

        $this->post('/api/v1/business/pilot-requests', self::request(['teamSize' => 5001]));
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->rows('business_pilot_requests'));
        self::assertSame(0, $this->rows('business_funnel_events'));
    }

    public function testRequestIsSavedOnceAndOnlyAdminsCanReadIt(): void
    {
        $start = gmdate('Y-m-d', strtotime('+30 days'));
        $first = self::request(['name' => '  Ana Test ', 'email' => ' Ana@Example.INVALID ', 'preferredStart' => $start]);
        $this->post('/api/v1/business/pilot-requests', $first);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['saved' => true], $this->json());
        // The same form sent again: a double click, or a retry after a lost answer.
        $this->post('/api/v1/business/pilot-requests', $first);
        self::assertResponseStatusCodeSame(201);
        $this->post('/api/v1/business/pilot-requests', self::request(['company' => 'Second Sample Ltd', 'preferredStart' => null]));
        self::assertResponseStatusCodeSame(201);
        self::assertSame(2, $this->rows('business_pilot_requests'));

        $this->client->request('GET', '/api/v1/admin/business/pilot-requests');
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/api/v1/admin/business/funnel');
        self::assertResponseStatusCodeSame(401);
        $player = $this->player();
        $this->signIn($player);
        $this->client->request('GET', '/api/v1/admin/business/pilot-requests');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/api/v1/admin/business/funnel');
        self::assertResponseStatusCodeSame(403);
        $this->db->executeStatement("update users set role = 'MODERATOR' where username = ?", [$player]);
        $this->signIn($player);
        $this->client->request('GET', '/api/v1/admin/business/pilot-requests');
        self::assertResponseStatusCodeSame(403);

        $admin = $this->player();
        $this->db->executeStatement("update users set role = 'ADMIN' where username = ?", [$admin]);
        $this->signIn($admin);
        $page = $this->getJson('/api/v1/admin/business/pilot-requests?limit=1');
        self::assertSame('Second Sample Ltd', $page['items'][0]['company']);
        self::assertNull($page['items'][0]['preferredStart']);
        self::assertNotNull($page['nextCursor']);
        $row = $this->getJson('/api/v1/admin/business/pilot-requests?limit=1&before='.$page['nextCursor'])['items'][0];
        self::assertSame(['Ana Test', 'ana@example.invalid', 'Sample Company Ltd', 40, $start], [$row['name'], $row['email'], $row['company'], $row['teamSize'], $row['preferredStart']]);
        self::assertNotNull($row['createdAt']);

        $funnel = $this->getJson('/api/v1/admin/business/funnel');
        self::assertSame(2, $funnel['requests']);
        // Both requests came from one browser on one day.
        self::assertSame(1, $funnel['steps']['pilot_request']);
    }

    public function testFunnelCountsAVisitorOncePerStepAndKeepsNoAddress(): void
    {
        foreach (['business_view', 'business_view', 'demo_start', 'demo_forest_change', 'demo_report_preview', 'pilot_cta'] as $event) {
            $this->post('/api/v1/business/events', ['event' => $event]);
            self::assertResponseStatusCodeSame(204);
        }
        self::assertSame(5, $this->rows('business_funnel_events'));
        $visitors = $this->db->fetchFirstColumn('select distinct visitor from business_funnel_events');
        self::assertCount(1, $visitors);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $visitors[0]);

        // Another address is another visitor.
        $this->post('/api/v1/business/events', ['event' => 'business_view'], server: ['REMOTE_ADDR' => '10.250.0.1']);
        self::assertSame(2, (int) $this->db->fetchOne("select count(*) from business_funnel_events where event = 'business_view'"));

        // Only the server may count a saved request, and only known steps are counted.
        foreach (['pilot_request', 'quest_completed', ''] as $event) {
            $this->post('/api/v1/business/events', ['event' => $event]);
            self::assertResponseStatusCodeSame(400);
        }
        // Browsers that ask not to be tracked, and crawlers, are answered and not counted.
        $this->post('/api/v1/business/events', ['event' => 'pilot_cta'], server: ['REMOTE_ADDR' => '10.250.0.2', 'HTTP_DNT' => '1']);
        self::assertResponseStatusCodeSame(204);
        $this->post('/api/v1/business/events', ['event' => 'pilot_cta'], server: ['REMOTE_ADDR' => '10.250.0.3', 'HTTP_SEC_GPC' => '1']);
        $this->post('/api/v1/business/events', ['event' => 'pilot_cta'], server: ['REMOTE_ADDR' => '10.250.0.4', 'HTTP_USER_AGENT' => 'ExampleBot/1.0']);
        self::assertSame(6, $this->rows('business_funnel_events'));

        // Nothing but the step, the daily hash and the time is kept.
        self::assertSame(['created_at', 'day', 'event', 'id', 'visitor'], $this->db->fetchFirstColumn(
            "select column_name from information_schema.columns where table_name = 'business_funnel_events' order by column_name"));
        self::assertSame(0, (int) $this->db->fetchOne("select count(*) from business_funnel_events where visitor like '%' || ? || '%'", [$this->ip]));
    }

    public function testASignedInPlayerKeepsTheirProgress(): void
    {
        $player = $this->signIn($this->player());
        $before = $this->playerState($player);

        foreach (['business_view', 'demo_start', 'demo_forest_change', 'demo_report_preview', 'pilot_cta'] as $event) {
            $this->post('/api/v1/business/events', ['event' => $event]);
            self::assertResponseStatusCodeSame(204);
        }
        $this->post('/api/v1/business/pilot-requests', self::request());
        self::assertResponseStatusCodeSame(201);

        self::assertSame($before, $this->playerState($player));
        // The request is not tied to the account that happened to be signed in.
        self::assertSame([], $this->db->fetchFirstColumn(
            "select column_name from information_schema.columns where table_name like 'business\\_%' and column_name like '%user%'"));
    }

    public function testRequestsAreRateLimited(): void
    {
        $this->reboot(['RATE_LIMIT_ENABLED' => '1']);

        for ($i = 0; $i < 8; ++$i) {
            $this->post('/api/v1/business/pilot-requests', self::request());
            self::assertResponseStatusCodeSame(201);
        }
        $this->post('/api/v1/business/pilot-requests', self::request());
        self::assertResponseStatusCodeSame(429);
        self::assertSame('rate_limited', $this->json()['code']);
        self::assertSame(8, $this->rows('business_pilot_requests'));
    }

    // ---- helpers --------------------------------------------------------------------------------

    /** A valid request with a key of its own. */
    private static function request(array $over = []): array
    {
        return $over + ['name' => 'Ana Test', 'email' => 'ana@example.invalid', 'company' => 'Sample Company Ltd', 'teamSize' => 40,
            'requestKey' => bin2hex(random_bytes(16))];
    }

    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    private function reboot(array $env): void
    {
        $this->db->rollBack();
        static::ensureKernelShutdown();
        $this->boot($env);
    }

    private function boot(array $env = []): void
    {
        foreach ($env + ['BUSINESS_PAGES' => '1', 'BUSINESS_PILOT_PRICE_EUR' => '490', 'RATE_LIMIT_ENABLED' => '0'] as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        // An address of its own per test, so the rate limiter starts with a full bucket.
        $this->ip = '10.'.random_int(1, 249).'.'.random_int(0, 255).'.'.random_int(1, 254);
        // The session and XSRF cookies are Secure when COOKIE_SECURE=1, so the browser speaks https.
        $this->client = static::createClient([], ['HTTPS' => 'on', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => $this->ip, 'HTTP_USER_AGENT' => self::BROWSER]);
        // One kernel for the whole test keeps the database connection, and with it the transaction.
        $this->client->disableReboot();
        $this->db = static::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('select current_database()'), 'These tests write rows: they need the test database');
        $this->db->beginTransaction();
    }

    private function rows(string $table): int
    {
        return (int) $this->db->fetchOne("select count(*) from $table");
    }

    /** Everything the game counts for one player. */
    private function playerState(int $userId): array
    {
        return [
            'stats' => $this->db->fetchAssociative('select * from user_stats where user_id = ?', [$userId]),
            'paths' => (int) $this->db->fetchOne('select count(*) from user_category_progress where user_id = ?', [$userId]),
            'unlocks' => (int) $this->db->fetchOne('select count(*) from user_unlocks where user_id = ?', [$userId]),
            'xp' => (int) $this->db->fetchOne('select count(*) from xp_transactions where user_id = ?', [$userId]),
            'completions' => (int) $this->db->fetchOne('select count(*) from challenge_completions where user_id = ?', [$userId]),
            'posts' => (int) $this->db->fetchOne('select count(*) from posts where author_id = ?', [$userId]),
            'achievements' => (int) $this->db->fetchOne('select count(*) from user_achievements where user_id = ?', [$userId]),
        ];
    }

    private function player(): string
    {
        $name = 'biz'.bin2hex(random_bytes(6));
        static::getContainer()->get(IdentityService::class)->register($name.'@example.invalid', $name, 'not-a-real-password', null, 'UTC');

        return $name;
    }

    /** Signs the browser in. Returns the member's id. */
    private function signIn(string $username): int
    {
        $this->post('/api/v1/auth/login', ['login' => $username, 'password' => 'not-a-real-password']);
        self::assertResponseIsSuccessful();

        return (int) $this->db->fetchOne('select id from users where username = ?', [$username]);
    }

    private function getJson(string $path): array
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    private function post(string $path, array $body, bool $csrf = true, array $server = []): void
    {
        if (null === $this->client->getCookieJar()->get('XSRF-TOKEN')) {
            $this->client->request('GET', '/api/v1/business/config');
        }
        $token = $this->client->getCookieJar()->get('XSRF-TOKEN')->getValue();
        $this->client->request('POST', $path, server: $server + ['CONTENT_TYPE' => 'application/json'] + ($csrf ? ['HTTP_X_XSRF_TOKEN' => $token] : []), content: json_encode((object) $body));
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
