<?php

namespace App\Tests\Identity;

use App\Identity\GoogleClient;
use App\Identity\IdentityService;
use App\Shared\Security\UserProvider;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Walks the sign-in through the HTTP endpoints with a fake Google token endpoint.
 * Runs against the test database, inside a transaction that is rolled back after each test.
 */
final class GoogleSignInTest extends WebTestCase
{
    private const string CLIENT_ID = 'test-client-id.apps.googleusercontent.com';
    /** The name the session cookie has with the mock session storage of the test environment. */
    private const string SESSION_COOKIE = 'MOCKSESSID';

    private KernelBrowser $client;
    private Connection $db;
    /** What the fake token endpoint answers: [status, body]. */
    private array $tokenAnswer = [200, []];
    /** Bodies of the requests the app sent to the fake token endpoint. */
    private array $tokenRequests = [];

    protected function setUp(): void
    {
        $this->boot(self::CLIENT_ID, 'test-secret');
    }

    protected function tearDown(): void
    {
        $this->db->rollBack();
        parent::tearDown();
    }

    public function testProvidersAndStartAreOffWithoutKeys(): void
    {
        $this->reboot('', '');

        self::assertSame(['google' => false], $this->getJson('/api/v1/auth/providers'));
        $this->client->request('GET', '/api/v1/auth/google');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('not_found', $this->json()['code']);
        $this->client->request('GET', '/api/v1/auth/google/callback?code=x&state=y');
        self::assertResponseStatusCodeSame(404);
    }

    public function testOneMissingKeyKeepsItOff(): void
    {
        $this->reboot(self::CLIENT_ID, '');

        self::assertSame(['google' => false], $this->getJson('/api/v1/auth/providers'));
    }

    public function testStartRedirectsToGoogleWithStateAndCallbackAddress(): void
    {
        self::assertSame(['google' => true], $this->getJson('/api/v1/auth/providers'));

        $this->client->request('GET', '/api/v1/auth/google');
        self::assertResponseStatusCodeSame(302);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        self::assertSame(self::CLIENT_ID, $query['client_id']);
        self::assertSame('https://localhost/api/v1/auth/google/callback', $query['redirect_uri']);
        self::assertSame('code', $query['response_type']);
        self::assertSame('openid email profile', $query['scope']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $query['state']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $query['nonce']);
        self::assertStringNotContainsString('test-secret', $location);
    }

    public function testStartOnAnotherHostNameMovesToThePublicOne(): void
    {
        $this->client->request('GET', '/api/v1/auth/google?next=/quests', server: ['HTTP_HOST' => 'www.other.test']);

        self::assertResponseRedirects('https://localhost/api/v1/auth/google?via=1&next=%2Fquests');
    }

    public function testCallbackWithoutStartOrWithWrongStateFails(): void
    {
        $this->client->request('GET', '/api/v1/auth/google/callback?code=abc&state=guess');
        self::assertResponseRedirects('/login?error=google_failed');

        $this->start();
        $this->client->request('GET', '/api/v1/auth/google/callback?code=abc&state=guess');
        self::assertResponseRedirects('/login?error=google_failed');
        self::assertSame([], $this->tokenRequests, 'No code is sent to Google for a request with a wrong state');
    }

    public function testStateWorksOnce(): void
    {
        $name = $this->googlePlayer('sub-once');
        $flow = $this->start();

        self::assertSame('/', $this->comeBack($flow, ['sub' => 'sub-once', 'email' => $name.'@example.invalid']));
        self::assertSame('/login?error=google_failed', $this->comeBack($flow, ['sub' => 'sub-once', 'email' => $name.'@example.invalid']));
    }

    public function testCancelAtGoogle(): void
    {
        $flow = $this->start();
        $this->client->request('GET', '/api/v1/auth/google/callback?error=access_denied&state='.$flow['state']);

        self::assertResponseRedirects('/login?error=google_cancelled');
        self::assertSame([], $this->tokenRequests);
    }

    public function testUnverifiedEmailIsRefused(): void
    {
        $email = self::unique().'@example.invalid';

        self::assertSame('/login?error=google_unverified', $this->comeBack($this->start(), ['email' => $email, 'email_verified' => false]));
        self::assertNull($this->sessionUser());
        self::assertFalse($this->db->fetchOne('select 1 from users where email = ?', [$email]));
        $this->client->request('GET', '/api/v1/auth/google/pending');
        self::assertResponseStatusCodeSame(404);
    }

    public static function badTokens(): iterable
    {
        yield 'another audience' => [['aud' => 'someone-else.apps.googleusercontent.com']];
        yield 'another issuer' => [['iss' => 'https://accounts.example.invalid']];
        yield 'expired' => [['exp' => time() - 10]];
        yield 'another nonce' => [['nonce' => str_repeat('0', 32)]];
        yield 'no subject' => [['sub' => '']];
        yield 'no email' => [['email' => null]];
    }

    #[DataProvider('badTokens')]
    public function testTokenWithWrongClaimsIsRefused(array $claims): void
    {
        $name = $this->googlePlayer('sub-claims');

        self::assertSame('/login?error=google_failed', $this->comeBack($this->start(), $claims + ['sub' => 'sub-claims', 'email' => $name.'@example.invalid']));
        self::assertNull($this->sessionUser());
    }

    public function testGoogleRefusingTheCodeFails(): void
    {
        $flow = $this->start();
        $this->tokenAnswer = [400, ['error' => 'invalid_grant']];
        $this->client->request('GET', '/api/v1/auth/google/callback?code=abc&state='.$flow['state']);

        self::assertResponseRedirects('/login?error=google_failed');
        self::assertNull($this->sessionUser());
    }

    public function testKnownGoogleAccountSignsIn(): void
    {
        $name = $this->googlePlayer('sub-known');
        $this->client->request('GET', '/api/v1/auth/google?next=/quests');
        $flow = $this->flowFromRedirect();

        // The address at Google may change. The subject is what identifies the account.
        self::assertSame('/quests', $this->comeBack($flow, ['sub' => 'sub-known', 'email' => 'renamed-'.$name.'@example.invalid']));
        self::assertSame($name, $this->sessionUser()['username']);
        self::assertSame('abc', $this->tokenRequests[0]['code']);
        self::assertSame('authorization_code', $this->tokenRequests[0]['grant_type']);
        self::assertSame('https://localhost/api/v1/auth/google/callback', $this->tokenRequests[0]['redirect_uri']);
        self::assertSame(self::CLIENT_ID, $this->tokenRequests[0]['client_id']);
    }

    #[DataProvider('unsafeTargets')]
    public function testReturnPageOutsideTheSiteIsIgnored(string $next): void
    {
        $name = $this->googlePlayer('sub-next');
        $this->client->request('GET', '/api/v1/auth/google?next='.rawurlencode($next));

        self::assertSame('/', $this->comeBack($this->flowFromRedirect(), ['sub' => 'sub-next', 'email' => $name.'@example.invalid']));
    }

    public static function unsafeTargets(): iterable
    {
        yield ['//evil.example.invalid/'];
        yield ['https://evil.example.invalid/'];
        yield ['/\\evil.example.invalid'];
        yield ['/api/v1/auth/logout'];
        yield ['quests'];
    }

    public function testSameEmailLinksTheAccountAndReplacesItsPassword(): void
    {
        $name = self::unique();
        $email = $name.'@example.invalid';
        $id = $this->identity()->register($email, $name, 'registered-by-someone', null, 'UTC')->id;
        // Whoever registered the address is signed in with the password.
        $this->post('/api/v1/auth/login', ['login' => $name, 'password' => 'registered-by-someone']);
        self::assertResponseStatusCodeSame(200);
        $oldSession = $this->client->getCookieJar()->get(self::SESSION_COOKIE);
        self::assertNotNull($oldSession);
        $before = static::getContainer()->get(UserProvider::class)->loadUserByIdentifier($name);
        $this->client->getCookieJar()->clear();
        self::assertNull($this->sessionUser());
        $this->client->getCookieJar()->set($oldSession);
        self::assertSame($id, $this->sessionUser()['id'], 'Putting the cookie back restores the session');
        $this->client->getCookieJar()->clear();

        // The owner of the Google account signs in from another browser.
        self::assertSame('/', $this->comeBack($this->start(), ['sub' => 'sub-link', 'email' => strtoupper($email)]));
        self::assertSame($id, $this->sessionUser()['id']);

        $row = $this->db->fetchAssociative('select google_sub, password_hash, auth_epoch from users where id = ?', [$id]);
        self::assertSame('sub-link', $row['google_sub']);
        self::assertSame(1, (int) $row['auth_epoch']);
        self::assertStringStartsWith('!', $row['password_hash']);
        self::assertFalse($this->identity()->verifyPassword($id, 'registered-by-someone'));
        self::assertSame(1, (int) $this->db->fetchOne("select count(*) from audit_events where action = 'user.google_linked' and target_id = ?", [$id]));
        self::assertFalse($this->getJson('/api/v1/me/profile')['hasPassword']);
        self::assertFalse($before->isEqualTo(static::getContainer()->get(UserProvider::class)->refreshUser($before)));

        // The session that was opened with the password is over, and the password is refused.
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($oldSession);
        self::assertNull($this->sessionUser());
        $this->post('/api/v1/auth/login', ['login' => $name, 'password' => 'registered-by-someone']);
        self::assertResponseStatusCodeSame(401);

        // The second sign-in finds the account by its subject and changes nothing.
        $this->client->getCookieJar()->clear();
        self::assertSame('/', $this->comeBack($this->start(), ['sub' => 'sub-link', 'email' => $email]));
        self::assertSame(1, (int) $this->db->fetchOne('select auth_epoch from users where id = ?', [$id]));
    }

    public function testEmailOfAnAccountLinkedToAnotherGoogleAccountIsRefused(): void
    {
        $name = $this->googlePlayer('sub-first');

        self::assertSame('/login?error=google_conflict', $this->comeBack($this->start(), ['sub' => 'sub-second', 'email' => $name.'@example.invalid']));
        self::assertNull($this->sessionUser());
        self::assertSame('sub-first', $this->db->fetchOne('select google_sub from users where username = ?', [$name]));
    }

    public function testSuspendedAccountIsRefused(): void
    {
        $name = $this->googlePlayer('sub-suspended');
        $this->db->executeStatement("update users set status = 'SUSPENDED' where username = ?", [$name]);

        self::assertSame('/login?error=account_blocked', $this->comeBack($this->start(), ['sub' => 'sub-suspended', 'email' => $name.'@example.invalid']));
        self::assertNull($this->sessionUser());
    }

    public function testSuspendedAccountWithTheSameEmailIsRefusedAndNotLinked(): void
    {
        $name = self::unique();
        $id = $this->identity()->register($name.'@example.invalid', $name, 'not-a-real-password', null, 'UTC')->id;
        $this->db->executeStatement("update users set status = 'SUSPENDED' where id = ?", [$id]);

        self::assertSame('/login?error=account_blocked', $this->comeBack($this->start(), ['sub' => 'sub-x', 'email' => $name.'@example.invalid']));
        self::assertNull($this->sessionUser());
        self::assertNull($this->db->fetchOne('select google_sub from users where id = ?', [$id]));
        self::assertTrue($this->identity()->verifyPassword($id, 'not-a-real-password'));
    }

    public function testNewPlayerConfirmsAgeBeforeTheAccountExists(): void
    {
        $name = self::unique();
        $email = $name.'.w@example.invalid';

        self::assertSame('/register/google', $this->comeBack($this->start(), ['sub' => 'sub-new', 'email' => $email, 'name' => 'Mira Walker']));
        self::assertNull($this->sessionUser());
        self::assertFalse($this->db->fetchOne('select 1 from users where email = ?', [$email]));

        $pending = $this->getJson('/api/v1/auth/google/pending');
        self::assertSame(['email' => $email, 'suggestedUsername' => $name.'_w', 'displayName' => 'Mira Walker'], $pending);

        $this->post('/api/v1/auth/google/complete', ['username' => $name, 'adult' => true], csrf: false);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf', $this->json()['code']);

        $this->post('/api/v1/auth/google/complete', ['username' => $name, 'adult' => false]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('validation_failed', $this->json()['code']);
        self::assertArrayHasKey('adult', $this->json()['fields']);
        $this->post('/api/v1/auth/google/complete', ['username' => $name]);
        self::assertResponseStatusCodeSame(400);
        self::assertFalse($this->db->fetchOne('select 1 from users where email = ?', [$email]));

        $this->post('/api/v1/auth/google/complete', ['username' => $name, 'adult' => true, 'timezone' => 'Europe/Belgrade']);
        self::assertResponseStatusCodeSame(201);
        $created = $this->json()['user'];
        self::assertSame(['id', 'username', 'role'], array_keys($created));
        self::assertSame($name, $created['username']);
        self::assertSame('USER', $created['role']);

        $row = $this->db->fetchAssociative(
            'select u.email, u.google_sub, u.password_hash, u.adult_confirmed_at, p.display_name, p.timezone
             from users u join user_profiles p on p.user_id = u.id where u.id = ?', [$created['id']]);
        self::assertSame($email, $row['email']);
        self::assertSame('sub-new', $row['google_sub']);
        self::assertStringStartsWith('!', $row['password_hash']);
        self::assertNotNull($row['adult_confirmed_at']);
        self::assertSame('Mira Walker', $row['display_name']);
        self::assertSame('Europe/Belgrade', $row['timezone']);

        self::assertSame($created['id'], $this->sessionUser()['id']);
        $this->client->request('GET', '/api/v1/auth/google/pending');
        self::assertResponseStatusCodeSame(404);

        // Later sign-ins go straight in.
        $this->client->getCookieJar()->clear();
        self::assertSame('/', $this->comeBack($this->start(), ['sub' => 'sub-new', 'email' => $email]));
        self::assertSame($created['id'], $this->sessionUser()['id']);
    }

    public function testTakenUsernameKeepsTheSignUpOpen(): void
    {
        $taken = self::unique();
        $this->identity()->register($taken.'@example.invalid', $taken, 'not-a-real-password', null, 'UTC');
        $email = $taken.'@mail.example.invalid';
        $this->comeBack($this->start(), ['sub' => 'sub-taken', 'email' => $email]);

        $suggested = $this->getJson('/api/v1/auth/google/pending')['suggestedUsername'];
        self::assertNotSame($taken, $suggested);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_]{3,24}$/', $suggested);

        $this->post('/api/v1/auth/google/complete', ['username' => strtoupper($taken), 'adult' => true]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('username_taken', $this->json()['code']);
        self::assertNull($this->sessionUser());

        $this->post('/api/v1/auth/google/complete', ['username' => $suggested, 'adult' => true]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame($suggested, $this->sessionUser()['username']);
    }

    public function testCompleteWithoutAGoogleSignInIsNotFound(): void
    {
        $this->client->request('GET', '/api/v1/auth/google/pending');
        self::assertResponseStatusCodeSame(404);

        $this->post('/api/v1/auth/google/complete', ['username' => self::unique(), 'adult' => true]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testGoogleOnlyAccountCanBeDeletedAndSignsUpAgain(): void
    {
        $name = $this->googlePlayer('sub-leaving');
        $email = $name.'@example.invalid';
        $this->comeBack($this->start(), ['sub' => 'sub-leaving', 'email' => $email]);
        $id = $this->sessionUser()['id'];

        $this->client->request('DELETE', '/api/v1/me', server: $this->jsonHeaders(), content: '{}');
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['DELETED', null], array_values($this->db->fetchAssociative('select status, google_sub from users where id = ?', [$id])));

        $this->client->getCookieJar()->clear();
        self::assertSame('/register/google', $this->comeBack($this->start(), ['sub' => 'sub-leaving', 'email' => $email]));
    }

    public function testPasswordAccountStillNeedsItsPasswordToBeDeleted(): void
    {
        $name = self::unique();
        $id = $this->identity()->register($name.'@example.invalid', $name, 'not-a-real-password', null, 'UTC')->id;
        $this->post('/api/v1/auth/login', ['login' => $name, 'password' => 'not-a-real-password']);
        self::assertTrue($this->getJson('/api/v1/me/profile')['hasPassword']);

        $this->client->request('DELETE', '/api/v1/me', server: $this->jsonHeaders(), content: '{}');
        self::assertResponseStatusCodeSame(403);
        self::assertSame('ACTIVE', $this->db->fetchOne('select status from users where id = ?', [$id]));
    }

    // ---- helpers ---------------------------------------------------------------------------------

    /** Starts the app with these Google keys and the fake token endpoint in place of the configured client. */
    private function boot(string $clientId, string $secret): void
    {
        // The session and XSRF cookies are Secure when COOKIE_SECURE=1, so the browser speaks https.
        $this->client = static::createClient([], ['HTTPS' => 'on', 'HTTP_HOST' => 'localhost']);
        // One kernel for the whole test keeps the database connection, and with it the transaction.
        $this->client->disableReboot();
        $this->db = static::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('select current_database()'), 'These tests write rows: they need the test database');
        $this->db->beginTransaction();
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame('https://oauth2.googleapis.com/token', $url);
            parse_str((string) $options['body'], $body);
            self::assertSame('test-secret', $body['client_secret']);
            unset($body['client_secret']);
            $this->tokenRequests[] = $body;

            return new MockResponse(json_encode($this->tokenAnswer[1]), ['http_code' => $this->tokenAnswer[0]]);
        });
        static::getContainer()->set(GoogleClient::class, new GoogleClient($http, new NullLogger(), $clientId, $secret, 'https://localhost'));
    }

    private function reboot(string $clientId, string $secret): void
    {
        $this->db->rollBack();
        static::ensureKernelShutdown();
        $this->boot($clientId, $secret);
    }

    /** Starts the sign-in. @return array{state: string, nonce: string} */
    private function start(): array
    {
        $this->client->request('GET', '/api/v1/auth/google');

        return $this->flowFromRedirect();
    }

    private function flowFromRedirect(): array
    {
        self::assertResponseStatusCodeSame(302);
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $query);

        return ['state' => $query['state'], 'nonce' => $query['nonce']];
    }

    /** Comes back from Google with an ID token that holds these claims. Returns the page the browser is sent to. */
    private function comeBack(array $flow, array $claims): string
    {
        $claims += [
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'exp' => time() + 3600,
            'nonce' => $flow['nonce'],
            'sub' => 'sub-'.self::unique(),
            'email_verified' => true,
        ];
        $encode = static fn (array $part): string => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');
        $this->tokenAnswer = [200, ['access_token' => 'unused', 'id_token' => $encode(['alg' => 'RS256']).'.'.$encode($claims).'.signature']];
        $this->client->request('GET', '/api/v1/auth/google/callback?code=abc&state='.$flow['state']);
        self::assertResponseStatusCodeSame(302);

        return (string) $this->client->getResponse()->headers->get('Location');
    }

    /** An existing player whose account is linked to this Google subject. Returns the username. */
    private function googlePlayer(string $sub): string
    {
        $name = self::unique();
        $this->identity()->registerWithGoogle($sub, $name.'@example.invalid', $name, null, 'UTC');

        return $name;
    }

    private function sessionUser(): ?array
    {
        return $this->getJson('/api/v1/auth/session')['user'];
    }

    private function getJson(string $path): array
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    private function post(string $path, array $body, bool $csrf = true): void
    {
        $this->client->request('POST', $path, server: $this->jsonHeaders($csrf), content: json_encode($body));
    }

    private function jsonHeaders(bool $csrf = true): array
    {
        if (null === $this->client->getCookieJar()->get('XSRF-TOKEN')) {
            $this->client->request('GET', '/api/v1/auth/providers');
        }
        $token = $this->client->getCookieJar()->get('XSRF-TOKEN')->getValue();

        return ['CONTENT_TYPE' => 'application/json'] + ($csrf ? ['HTTP_X_XSRF_TOKEN' => $token] : []);
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function identity(): IdentityService
    {
        return static::getContainer()->get(IdentityService::class);
    }

    private static function unique(): string
    {
        return 'g'.bin2hex(random_bytes(6));
    }
}
