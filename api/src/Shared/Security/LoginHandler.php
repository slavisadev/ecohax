<?php

namespace App\Shared\Security;

use App\Shared\Http\Problem;
use App\Shared\Json;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AccountStatusException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/** JSON responses for the login endpoint and for requests that need a session or a role. */
final class LoginHandler implements AuthenticationSuccessHandlerInterface, AuthenticationFailureHandlerInterface,
    AuthenticationEntryPointInterface, AccessDeniedHandlerInterface
{
    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $user = $token->getUser();
        \assert($user instanceof AuthUser);

        return Json::ok(['user' => self::sessionUser($user)]);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        if ($exception instanceof AccountStatusException) {
            return Problem::response(403, 'account_disabled', 'This account is suspended', $request->getPathInfo());
        }

        return Problem::response(401, 'bad_credentials', 'Wrong email/username or password', $request->getPathInfo());
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return Problem::response(401, 'unauthenticated', 'Please sign in', $request->getPathInfo());
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): Response
    {
        return Problem::response(403, 'forbidden', 'You are not allowed to do that', $request->getPathInfo());
    }

    public static function sessionUser(AuthUser $user): array
    {
        return ['id' => $user->id, 'username' => $user->username, 'role' => $user->role];
    }
}
