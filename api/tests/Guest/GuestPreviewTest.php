<?php

namespace App\Tests\Guest;

use App\Community\CommunityService;
use App\Guest\GuestService;
use App\Identity\IdentityService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Walks the guest preview through the HTTP endpoints.
 * Runs against the test database, inside a transaction that is rolled back after each test.
 */
final class GuestPreviewTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $db;
    private ?string $envBefore = null;

    protected function setUp(): void
    {
        $this->envBefore = $_ENV['GUEST_ACCESS'] ?? null;
        $this->boot(true);
    }

    protected function tearDown(): void
    {
        $this->db->rollBack();
        if (null === $this->envBefore) {
            unset($_ENV['GUEST_ACCESS'], $_SERVER['GUEST_ACCESS']);
        } else {
            $_ENV['GUEST_ACCESS'] = $_SERVER['GUEST_ACCESS'] = $this->envBefore;
        }
        parent::tearDown();
    }

    public function testClosedWithoutTheSwitch(): void
    {
        $this->db->rollBack();
        static::ensureKernelShutdown();
        $this->boot(false);
        $users = $this->userCount();

        self::assertSame(['enabled' => false], $this->getJson('/api/v1/auth/guest'));
        $this->post('/api/v1/auth/guest', ['played' => true]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame($users, $this->userCount());
        self::assertNull($this->getJson('/api/v1/auth/session')['user']);
    }

    public function testEntryNeedsTheCsrfHeader(): void
    {
        $users = $this->userCount();

        $this->post('/api/v1/auth/guest', [], csrf: false);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($users, $this->userCount());
    }

    public function testFreshGuestIsSignedInAndStartsAtOnboarding(): void
    {
        self::assertSame(['enabled' => true], $this->getJson('/api/v1/auth/guest'));

        $this->post('/api/v1/auth/guest', ['timezone' => 'Europe/Belgrade']);

        self::assertResponseStatusCodeSame(201);
        $user = $this->json()['user'];
        self::assertMatchesRegularExpression('/^guest_[0-9a-f]{10}$/', $user['username']);
        self::assertSame('USER', $user['role']);
        self::assertSame($user, $this->getJson('/api/v1/auth/session')['user']);
        $profile = $this->getJson('/api/v1/me/profile');
        self::assertTrue($profile['guest']);
        self::assertFalse($profile['onboarded']);
        self::assertFalse($profile['hasPassword']);
        self::assertSame('Europe/Belgrade', $profile['timezone']);
        self::assertStringEndsWith('@'.IdentityService::GUEST_DOMAIN, $profile['email']);
        self::assertSame(0, $this->getJson('/api/v1/me/grove')['count']);
    }

    public function testPlayedInGuestSkipsOnboardingAndHasProgress(): void
    {
        $this->post('/api/v1/auth/guest', ['played' => true]);

        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['user']['id'];
        $profile = $this->getJson('/api/v1/me/profile');
        self::assertTrue($profile['guest']);
        self::assertTrue($profile['onboarded']);
        self::assertSame(['waste', 'energy', 'mobility'], $profile['starterCategories']);
        // Four quests done today through the real rules, three of them grove habits.
        self::assertSame(4, (int) $this->db->fetchOne("select count(*) from challenge_completions where user_id = ? and status = 'APPROVED'", [$id]));
        self::assertSame(35, (int) $this->db->fetchOne('select sum(amount) from xp_transactions where user_id = ?', [$id]));
        self::assertSame(3, $this->getJson('/api/v1/me/grove')['count']);
        // Two more quests are started and the weekly one has two trips logged.
        self::assertSame(3, (int) $this->db->fetchOne("select count(*) from user_challenges where user_id = ? and status = 'ACTIVE' and challenge_id not in (select challenge_id from challenge_completions where user_id = ?)", [$id, $id]));
        self::assertSame(2, (int) $this->db->fetchOne('select sum(l.value) from user_habit_logs l join user_challenges uc on uc.id = l.user_challenge_id where uc.user_id = ?', [$id]));
    }

    public function testGuestIsAnOrdinaryPlayerWithoutAPassword(): void
    {
        $this->post('/api/v1/auth/guest', []);
        $username = $this->json()['user']['username'];

        $this->client->request('GET', '/api/v1/admin/users');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/api/v1/moderation/reports');
        self::assertResponseStatusCodeSame(403);

        // Nobody can come back to a guest account: it has no password.
        $this->post('/api/v1/auth/logout', []);
        self::assertNull($this->getJson('/api/v1/auth/session')['user']);
        $this->post('/api/v1/auth/login', ['login' => $username, 'password' => '']);
        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());
        $this->post('/api/v1/auth/login', ['login' => $username, 'password' => 'guest-password-1']);
        self::assertResponseStatusCodeSame(401);
        self::assertNull($this->getJson('/api/v1/auth/session')['user']);
    }

    public function testEnteringAgainGivesANewGuest(): void
    {
        $this->post('/api/v1/auth/guest', []);
        $first = $this->json()['user'];
        $this->post('/api/v1/auth/guest', ['played' => true]);
        $second = $this->json()['user'];

        self::assertNotSame($first['id'], $second['id']);
        self::assertSame($second, $this->getJson('/api/v1/auth/session')['user']);
    }

    public function testPurgeRemovesGuestsAndWhatTheyMadeAndNobodyElse(): void
    {
        $player = static::getContainer()->get(IdentityService::class)
            ->register('p'.bin2hex(random_bytes(5)).'@example.invalid', 'p'.bin2hex(random_bytes(5)), 'a-long-test-password', null, null);
        $community = static::getContainer()->get(CommunityService::class);
        $playerPost = $community->createPost($player->id, null, null, null, 'A post by a player', null, null);

        $this->post('/api/v1/auth/guest', ['played' => true]);
        $guest = $this->json()['user'];
        $guestPost = $community->createPost($guest['id'], null, null, null, 'A post by a guest', null, null);
        // The guest and the player talk to each other on both posts.
        $guestComment = $community->addComment($guest['id'], $playerPost['id'], 'Guest comment', null);
        $community->addComment($player->id, $playerPost['id'], 'Reply to the guest', $guestComment['id']);
        $community->addComment($player->id, $guestPost['id'], 'Comment on the guest post', null);
        $community->react($player->id, $guestPost['id'], 'LIKE');
        $community->follow($guest['id'], $player->username);

        $guests = static::getContainer()->get(GuestService::class);
        self::assertSame(0, $guests->purge(1), 'A guest of today is younger than a day');
        self::assertSame(1, $guests->purge(null));

        self::assertSame(0, (int) $this->db->fetchOne('select count(*) from users where id = ?', [$guest['id']]));
        self::assertSame(0, (int) $this->db->fetchOne('select count(*) from posts where id = ?', [$guestPost['id']]));
        self::assertSame(0, (int) $this->db->fetchOne('select count(*) from xp_transactions where user_id = ?', [$guest['id']]));
        self::assertSame(1, (int) $this->db->fetchOne('select count(*) from users where id = ?', [$player->id]));
        self::assertSame(1, (int) $this->db->fetchOne('select count(*) from posts where id = ?', [$playerPost['id']]));
        // The player's reply to the guest's comment stays, now as a top-level comment.
        self::assertSame([null], $this->db->fetchFirstColumn('select parent_id from comments where post_id = ?', [$playerPost['id']]));
        // The signed-in guest is gone, so the session is too.
        self::assertNull($this->getJson('/api/v1/auth/session')['user']);
    }

    private function boot(bool $open): void
    {
        $_ENV['GUEST_ACCESS'] = $_SERVER['GUEST_ACCESS'] = $open ? '1' : '0';
        // The session and XSRF cookies are Secure when COOKIE_SECURE=1, so the browser speaks https.
        $this->client = static::createClient([], ['HTTPS' => 'on', 'HTTP_HOST' => 'localhost']);
        // One kernel for the whole test keeps the database connection, and with it the transaction.
        $this->client->disableReboot();
        $this->db = static::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('select current_database()'), 'These tests write rows: they need the test database');
        $this->db->beginTransaction();
    }

    private function userCount(): int
    {
        return (int) $this->db->fetchOne('select count(*) from users');
    }

    private function getJson(string $path): array
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    private function post(string $path, array $body, bool $csrf = true): void
    {
        if (null === $this->client->getCookieJar()->get('XSRF-TOKEN')) {
            $this->client->request('GET', '/api/v1/auth/guest');
        }
        $token = $this->client->getCookieJar()->get('XSRF-TOKEN')->getValue();
        $this->client->request('POST', $path, server: ['CONTENT_TYPE' => 'application/json'] + ($csrf ? ['HTTP_X_XSRF_TOKEN' => $token] : []), content: json_encode((object) $body));
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
