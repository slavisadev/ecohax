<?php

namespace App\Identity;

use App\Identity\Input\RegisterInput;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use App\Shared\Security\LoginHandler;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** POST /api/v1/auth/login is handled by the firewall's json_login (see LoginHandler). */
#[Route('/api/v1/auth')]
final class AuthController
{
    public function __construct(private readonly IdentityService $identity, private readonly Security $security)
    {
    }

    /** Returns the current session (user may be null). The response also issues the CSRF cookie. */
    #[Route('/session', methods: ['GET'])]
    public function session(): Response
    {
        $user = $this->security->getUser();

        return Json::ok(['user' => $user instanceof AuthUser ? LoginHandler::sessionUser($user) : null]);
    }

    #[Route('/register', methods: ['POST'])]
    public function register(#[MapRequestPayload] RegisterInput $in): Response
    {
        $user = $this->identity->register($in->email, $in->username, $in->password, $in->displayName, $in->timezone);
        $this->security->login($user, 'json_login', 'main');

        return Json::ok(['user' => LoginHandler::sessionUser($user)], 201);
    }

    /** The firewall's json_login answers this path; the route only has to exist for the router. */
    #[Route('/login', methods: ['POST'])]
    public function login(): Response
    {
        throw new \LogicException('Handled by the json_login authenticator.');
    }

    #[Route('/logout', methods: ['POST'])]
    public function logout(Request $request, TokenStorageInterface $tokens): Response
    {
        if ($request->hasSession()) {
            $request->getSession()->invalidate();
        }
        $tokens->setToken(null);

        return Json::noContent();
    }
}
