<?php

namespace App\Discussions;

use App\Shared\Cursor;
use App\Shared\Input;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class DiscussionController
{
    public function __construct(private readonly DiscussionService $discussions)
    {
    }

    #[Route('/api/v1/discussions', methods: ['GET'])]
    public function list(
        #[CurrentUser] ?AuthUser $me = null,
        #[MapQueryParameter] ?string $category = null,
        #[MapQueryParameter] ?string $kind = null,
        #[MapQueryParameter] ?string $before = null,
        #[MapQueryParameter] ?string $limit = null,
    ): Response {
        return Json::ok($this->discussions->topics($me?->id, $category, $kind, Cursor::before($before), Cursor::limit($limit)));
    }

    #[Route('/api/v1/discussions', methods: ['POST'])]
    public function create(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $in = $request->getPayload()->all();

        return Json::ok($this->discussions->create($me->id, Input::text($in, 'category', 60, true), strtoupper(Input::text($in, 'kind', 20, true)),
            Input::text($in, 'title', 120, true, 5), Input::text($in, 'body', 4000, true), Input::int($in, 'challengeId')), 201);
    }

    #[Route('/api/v1/discussions/{id<\d+>}', methods: ['GET'])]
    public function topic(int $id, #[CurrentUser] ?AuthUser $me = null): Response
    {
        return Json::ok($this->discussions->topic($id, $me?->id));
    }

    #[Route('/api/v1/discussions/{id<\d+>}', methods: ['DELETE'])]
    public function delete(#[CurrentUser] AuthUser $me, int $id): Response
    {
        $this->discussions->deleteTopic($me->id, $id);

        return Json::noContent();
    }

    #[Route('/api/v1/discussions/{id<\d+>}/replies', methods: ['POST'])]
    public function reply(#[CurrentUser] AuthUser $me, int $id, Request $request): Response
    {
        $in = $request->getPayload()->all();

        return Json::ok($this->discussions->reply($me->id, $id, Input::text($in, 'body', 2000, true), Input::int($in, 'parentId')), 201);
    }

    #[Route('/api/v1/discussion-replies/{id<\d+>}', methods: ['DELETE'])]
    public function deleteReply(#[CurrentUser] AuthUser $me, int $id): Response
    {
        $this->discussions->deleteReply($me->id, $id);

        return Json::noContent();
    }
}
