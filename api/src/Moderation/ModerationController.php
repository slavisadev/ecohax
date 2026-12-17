<?php

namespace App\Moderation;

use App\Shared\ApiException;
use App\Shared\Input;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ModerationController
{
    public function __construct(private readonly ModerationService $moderation)
    {
    }

    #[Route('/api/v1/reports', methods: ['POST'])]
    public function report(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $in = $request->getPayload()->all();
        $this->moderation->report($me->id, strtoupper(Input::text($in, 'targetType', 20, true)), self::targetId($in),
            strtoupper(Input::text($in, 'reason', 30, true)), Input::text($in, 'details', 500));

        return Json::noContent();
    }

    #[Route('/api/v1/moderation/reports', methods: ['GET'])]
    public function reports(): Response
    {
        return Json::ok($this->moderation->openReports());
    }

    #[Route('/api/v1/moderation/resolve', methods: ['POST'])]
    public function resolve(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $in = $request->getPayload()->all();
        $this->moderation->resolve($me->id, strtoupper(Input::text($in, 'targetType', 20, true)), self::targetId($in),
            strtoupper(Input::text($in, 'action', 30, true)), Input::text($in, 'reason', 500));

        return Json::noContent();
    }

    #[Route('/api/v1/moderation/reviews', methods: ['GET'])]
    public function reviews(): Response
    {
        return Json::ok($this->moderation->pendingReviews());
    }

    #[Route('/api/v1/moderation/reviews/{completionId<\d+>}', methods: ['POST'])]
    public function review(#[CurrentUser] AuthUser $me, int $completionId, Request $request): Response
    {
        $in = $request->getPayload()->all();

        return Json::ok($this->moderation->review($me->id, $completionId, strtoupper(Input::text($in, 'decision', 20, true)), Input::text($in, 'notes', 500)));
    }

    #[Route('/api/v1/moderation/users/{id<\d+>}/suspend', methods: ['POST'])]
    public function suspend(#[CurrentUser] AuthUser $me, int $id, Request $request): Response
    {
        $this->moderation->setUserStatus($me->id, $id, true, Input::text($request->getPayload()->all(), 'reason', 500));

        return Json::noContent();
    }

    #[Route('/api/v1/moderation/users/{id<\d+>}/unsuspend', methods: ['POST'])]
    public function unsuspend(#[CurrentUser] AuthUser $me, int $id, Request $request): Response
    {
        $this->moderation->setUserStatus($me->id, $id, false, Input::text($request->getPayload()->all(), 'reason', 500));

        return Json::noContent();
    }

    #[Route('/api/v1/moderation/actions', methods: ['GET'])]
    public function actions(): Response
    {
        return Json::ok($this->moderation->recentActions());
    }

    private static function targetId(array $in): int
    {
        return Input::int($in, 'targetId') ?? throw new ApiException(400, 'validation_failed', 'TargetId is required');
    }
}
