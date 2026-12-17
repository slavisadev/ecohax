<?php

namespace App\Progression;

use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ProgressionController
{
    public function __construct(private readonly ProgressionService $progression)
    {
    }

    #[Route('/api/v1/me/progression', methods: ['GET'])]
    public function progression(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->progression->view($me->id));
    }

    #[Route('/api/v1/me/achievements', methods: ['GET'])]
    public function achievements(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->progression->achievements($me->id));
    }

    #[Route('/api/v1/me/achievements/showcase', methods: ['PUT'])]
    public function showcase(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $ids = $request->getPayload()->all()['achievementIds'] ?? null;
        if (!\is_array($ids)) {
            throw ApiException::badRequest('validation_failed', 'achievementIds is required');
        }
        $this->progression->setShowcase($me->id, array_map('intval', $ids));

        return Json::ok($this->progression->showcase($me->id));
    }
}
