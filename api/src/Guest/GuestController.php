<?php

namespace App\Guest;

use App\Guest\Input\GuestInput;
use App\Shared\Json;
use App\Shared\Security\LoginHandler;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Entry to the guest preview. Public, like the other /api/v1/auth routes. */
#[Route('/api/v1/auth/guest')]
final class GuestController
{
    public function __construct(private readonly GuestService $guests, private readonly Security $security)
    {
    }

    /** Tells the web app whether the guest preview is open. */
    #[Route('', methods: ['GET'])]
    public function status(): Response
    {
        return Json::ok(['enabled' => $this->guests->enabled()]);
    }

    /** Creates a guest account and signs it in, replacing whoever was signed in. */
    #[Route('', methods: ['POST'])]
    public function enter(#[MapRequestPayload] GuestInput $in): Response
    {
        $user = $this->guests->enter($in->played, $in->timezone);
        $this->security->login($user, 'json_login', 'main');

        return Json::ok(['user' => LoginHandler::sessionUser($user)], 201);
    }
}
