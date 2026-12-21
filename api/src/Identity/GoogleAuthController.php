<?php

namespace App\Identity;

use App\Identity\Input\GoogleCompleteInput;
use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Security\LoginHandler;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccountStatusException;

/**
 * Sign-in with Google. The browser leaves the web app for /api/v1/auth/google and comes back to a web page:
 * "/" (or the page asked for) when signed in, /register/google for a new player, /login?error=<code> on failure.
 */
#[Route('/api/v1/auth')]
final class GoogleAuthController
{
    private const string FLOW = 'google.flow';
    private const string PENDING = 'google.pending';
    private const int FLOW_SECONDS = 600;
    private const int PENDING_SECONDS = 1800;

    public function __construct(
        private readonly GoogleClient $google,
        private readonly IdentityService $identity,
        private readonly Security $security,
    ) {
    }

    /** Tells the web app which sign-in buttons to show. */
    #[Route('/providers', methods: ['GET'])]
    public function providers(): Response
    {
        return Json::ok(['google' => $this->google->enabled()]);
    }

    #[Route('/google', methods: ['GET'])]
    public function start(Request $request): Response
    {
        $this->requireEnabled();
        $next = self::safePath($request->query->all()['next'] ?? null);
        // The session cookie belongs to one host, and Google returns to the public one. A visitor on another
        // host name of the site starts again there. "via" stops a loop if PUBLIC_URL is wrong.
        if ($request->getHost() !== $this->google->host() && !$request->query->has('via')) {
            return new RedirectResponse($this->google->origin().'/api/v1/auth/google?via=1'.(null === $next ? '' : '&next='.rawurlencode($next)));
        }
        $flow = ['state' => bin2hex(random_bytes(16)), 'nonce' => bin2hex(random_bytes(16)), 'next' => $next, 'at' => time()];
        $request->getSession()->set(self::FLOW, $flow);

        return new RedirectResponse($this->google->authorizationUrl($flow['state'], $flow['nonce']));
    }

    #[Route('/google/callback', methods: ['GET'])]
    public function callback(Request $request): Response
    {
        $this->requireEnabled();
        $session = $request->getSession();
        $flow = $session->remove(self::FLOW);
        $query = $request->query->all();
        if (isset($query['error'])) {
            return self::failed('access_denied' === $query['error'] ? 'google_cancelled' : 'google_failed');
        }
        $state = $query['state'] ?? null;
        $code = $query['code'] ?? null;
        if (!\is_array($flow) || time() - $flow['at'] > self::FLOW_SECONDS
            || !\is_string($state) || !hash_equals($flow['state'], $state) || !\is_string($code) || '' === $code) {
            return self::failed('google_failed');
        }
        try {
            $google = $this->google->identity($code, $flow['nonce']);
            $user = $this->identity->findForGoogle($google['sub'], $google['email']);
            if (null === $user) {
                // A new player has to confirm the age rule first, so the account is created by complete().
                $session->set(self::PENDING, $google + ['at' => time()]);

                return new RedirectResponse('/register/google');
            }
            $this->security->login($user, 'json_login', 'main');
        } catch (GoogleFailure $e) {
            return self::failed($e->errorCode);
        } catch (AccountStatusException) {
            return self::failed('account_blocked');
        }
        $session->remove(self::PENDING);

        return new RedirectResponse($flow['next'] ?? '/');
    }

    /** What the sign-up page for a new Google player shows. */
    #[Route('/google/pending', methods: ['GET'])]
    public function pending(Request $request): Response
    {
        $pending = $this->pendingSignUp($request);

        return Json::ok([
            'email' => $pending['email'],
            'suggestedUsername' => $this->identity->suggestUsername($pending['email']),
            'displayName' => null === $pending['name'] ? null : mb_substr($pending['name'], 0, 40),
        ]);
    }

    #[Route('/google/complete', methods: ['POST'])]
    public function complete(Request $request, #[MapRequestPayload] GoogleCompleteInput $in): Response
    {
        $pending = $this->pendingSignUp($request);
        $name = $in->displayName ?? (null === $pending['name'] ? null : mb_substr($pending['name'], 0, 40));
        $user = $this->identity->registerWithGoogle($pending['sub'], $pending['email'], $in->username, $name, $in->timezone);
        $request->getSession()->remove(self::PENDING);
        $this->security->login($user, 'json_login', 'main');

        return Json::ok(['user' => LoginHandler::sessionUser($user)], 201);
    }

    /** @return array{sub: string, email: string, name: ?string, at: int} */
    private function pendingSignUp(Request $request): array
    {
        $pending = $request->hasPreviousSession() ? $request->getSession()->get(self::PENDING) : null;
        if (!\is_array($pending) || time() - $pending['at'] > self::PENDING_SECONDS) {
            throw ApiException::notFound('Google sign-up');
        }

        return $pending;
    }

    private function requireEnabled(): void
    {
        if (!$this->google->enabled()) {
            throw ApiException::notFound('Google sign-in');
        }
    }

    private static function failed(string $code): RedirectResponse
    {
        return new RedirectResponse('/login?error='.$code);
    }

    /** Only a path on this site is accepted as the page to return to. */
    private static function safePath(mixed $path): ?string
    {
        if (!\is_string($path) || \strlen($path) > 200 || 1 !== preg_match('#^/(?![/\\\\])[A-Za-z0-9_\-./?=&%~]*$#', $path) || str_starts_with($path, '/api/')) {
            return null;
        }

        return $path;
    }
}
