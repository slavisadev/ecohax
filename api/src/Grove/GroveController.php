<?php

namespace App\Grove;

use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class GroveController
{
    public function __construct(private readonly GroveService $grove)
    {
    }

    #[Route('/api/v1/me/grove', methods: ['GET'])]
    public function grove(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->grove->view($me->id));
    }
}
