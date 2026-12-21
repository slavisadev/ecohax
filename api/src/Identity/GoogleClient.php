<?php

namespace App\Identity;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google sign-in with the OAuth 2.0 authorization code flow (OpenID Connect).
 * The feature is off until GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET are both set.
 * The service is public so that the tests can replace it with one that talks to a fake Google.
 */
#[Autoconfigure(public: true)]
final class GoogleClient
{
    private const string AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const array ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'default::GOOGLE_CLIENT_ID')] private readonly ?string $clientId,
        #[Autowire(env: 'default::GOOGLE_CLIENT_SECRET')] #[\SensitiveParameter] private readonly ?string $clientSecret,
        #[Autowire(env: 'PUBLIC_URL')] private readonly string $publicUrl,
    ) {
    }

    public function enabled(): bool
    {
        return '' !== trim((string) $this->clientId) && '' !== trim((string) $this->clientSecret);
    }

    /** The public origin of the site, for example https://ecohax.com. */
    public function origin(): string
    {
        return rtrim($this->publicUrl, '/');
    }

    public function host(): string
    {
        return (string) parse_url($this->publicUrl, \PHP_URL_HOST);
    }

    /** Must match an "Authorized redirect URI" of the OAuth client in Google Cloud exactly. */
    public function redirectUri(): string
    {
        return $this->origin().'/api/v1/auth/google/callback';
    }

    public function authorizationUrl(string $state, string $nonce): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'prompt' => 'select_account',
        ]);
    }

    /**
     * Exchanges the authorization code for the identity of the Google account.
     *
     * @return array{sub: string, email: string, name: ?string}
     */
    public function identity(#[\SensitiveParameter] string $code, string $nonce): array
    {
        try {
            $response = $this->http->request('POST', self::TOKEN_URL, [
                'body' => [
                    'code' => $code,
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'redirect_uri' => $this->redirectUri(),
                    'grant_type' => 'authorization_code',
                ],
                'timeout' => 10,
                'max_duration' => 15,
            ]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Google token request failed', ['reason' => $e::class]);
            throw new GoogleFailure('google_failed');
        }
        if (200 !== $status || !\is_string($data['id_token'] ?? null)) {
            $this->logger->warning('Google refused the authorization code', ['status' => $status, 'error' => \is_string($data['error'] ?? null) ? $data['error'] : null]);
            throw new GoogleFailure('google_failed');
        }

        return $this->verify(self::claims($data['id_token']), $nonce);
    }

    /**
     * The ID token comes straight from Google over TLS, so its signature is not checked
     * (https://developers.google.com/identity/openid-connect/openid-connect#obtainuserinfo). The claims still are.
     */
    private function verify(array $claims, string $nonce): array
    {
        $sub = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        $valid = \in_array($claims['iss'] ?? null, self::ISSUERS, true)
            && ($claims['aud'] ?? null) === $this->clientId
            && is_numeric($claims['exp'] ?? null) && (int) $claims['exp'] > time()
            && \is_string($claims['nonce'] ?? null) && hash_equals($nonce, $claims['nonce'])
            && \is_string($sub) && '' !== $sub
            && \is_string($email) && false !== filter_var($email, \FILTER_VALIDATE_EMAIL) && \strlen($email) <= 254;
        if (!$valid) {
            $this->logger->warning('Google ID token did not pass the claim checks');
            throw new GoogleFailure('google_failed');
        }
        if (!\in_array($claims['email_verified'] ?? null, [true, 'true'], true)) {
            throw new GoogleFailure('google_unverified');
        }
        $name = \is_string($claims['name'] ?? null) ? trim($claims['name']) : '';

        return ['sub' => $sub, 'email' => $email, 'name' => '' === $name ? null : $name];
    }

    private static function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);
        $json = 3 === \count($parts) ? base64_decode(strtr($parts[1], '-_', '+/'), true) : false;
        $claims = false === $json ? null : json_decode($json, true);
        if (!\is_array($claims)) {
            throw new GoogleFailure('google_failed');
        }

        return $claims;
    }
}
