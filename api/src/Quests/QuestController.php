<?php

namespace App\Quests;

use App\Shared\ApiException;
use App\Shared\Cursor;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The player's quests. Path ids are challenge ids: a player has at most one quest per challenge. */
#[Route('/api/v1/me')]
final class QuestController
{
    public function __construct(private readonly QuestService $quests)
    {
    }

    #[Route('/challenges', methods: ['GET'])]
    public function mine(#[CurrentUser] AuthUser $me, #[MapQueryParameter] string $status = 'ACTIVE'): Response
    {
        return Json::ok($this->quests->myQuests($me->id, strtoupper($status)));
    }

    #[Route('/challenges', methods: ['POST'])]
    public function start(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $id = $request->getPayload()->all()['challengeId'] ?? null;
        if (!is_numeric($id)) {
            throw new ApiException(400, 'validation_failed', 'challengeId is required');
        }

        return Json::ok($this->quests->start($me->id, (int) $id), 201);
    }

    #[Route('/challenges/{challengeId<\d+>}', methods: ['GET'])]
    public function one(#[CurrentUser] AuthUser $me, int $challengeId): Response
    {
        return Json::ok($this->quests->myQuest($me->id, $challengeId));
    }

    #[Route('/challenges/{challengeId<\d+>}', methods: ['DELETE'])]
    public function abandon(#[CurrentUser] AuthUser $me, int $challengeId): Response
    {
        $this->quests->abandon($me->id, $challengeId);

        return Json::noContent();
    }

    #[Route('/challenges/{challengeId<\d+>}/logs', methods: ['POST'])]
    public function log(#[CurrentUser] AuthUser $me, int $challengeId, Request $request): Response
    {
        $in = $request->getPayload()->all();
        $date = $in['date'] ?? null;

        return Json::ok($this->quests->log($me->id, $challengeId, \is_string($date) ? $date : null, (int) ($in['value'] ?? 1)));
    }

    #[Route('/challenges/{challengeId<\d+>}/logs/{date}', methods: ['DELETE'])]
    public function unlog(#[CurrentUser] AuthUser $me, int $challengeId, string $date): Response
    {
        return Json::ok($this->quests->unlog($me->id, $challengeId, $date));
    }

    #[Route('/challenges/{challengeId<\d+>}/steps/{stepId<\d+>}', methods: ['PUT'])]
    public function stepDone(#[CurrentUser] AuthUser $me, int $challengeId, int $stepId): Response
    {
        return Json::ok($this->quests->setStep($me->id, $challengeId, $stepId, true));
    }

    #[Route('/challenges/{challengeId<\d+>}/steps/{stepId<\d+>}', methods: ['DELETE'])]
    public function stepUndone(#[CurrentUser] AuthUser $me, int $challengeId, int $stepId): Response
    {
        return Json::ok($this->quests->setStep($me->id, $challengeId, $stepId, false));
    }

    #[Route('/challenges/{challengeId<\d+>}/completions', methods: ['POST'])]
    public function complete(#[CurrentUser] AuthUser $me, int $challengeId, Request $request): Response
    {
        $in = $request->getPayload()->all();
        $note = $in['note'] ?? null;
        if (null !== $note && (!\is_string($note) || mb_strlen($note) > 500)) {
            throw new ApiException(400, 'validation_failed', 'The note can be up to 500 characters');
        }

        return Json::ok($this->quests->submit($me->id, $challengeId, $note,
            \is_array($in['mediaIds'] ?? null) ? $in['mediaIds'] : null,
            \is_array($in['quizAnswers'] ?? null) ? $in['quizAnswers'] : null,
            $request->headers->get('Idempotency-Key')), 201);
    }

    #[Route('/completions', methods: ['GET'])]
    public function history(#[CurrentUser] AuthUser $me, #[MapQueryParameter] ?string $before = null, #[MapQueryParameter] ?string $limit = null): Response
    {
        return Json::ok($this->quests->history($me->id, Cursor::before($before), Cursor::limit($limit)));
    }

    #[Route('/recommendations', methods: ['GET'])]
    public function recommendations(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->quests->recommendations($me->id, 4));
    }
}
