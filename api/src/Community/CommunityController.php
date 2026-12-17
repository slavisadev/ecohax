<?php

namespace App\Community;

use App\Identity\IdentityService;
use App\Shared\Cursor;
use App\Shared\Input;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class CommunityController
{
    public function __construct(private readonly CommunityService $community, private readonly IdentityService $identity)
    {
    }

    #[Route('/api/v1/feed', methods: ['GET'])]
    public function feed(
        #[CurrentUser] ?AuthUser $me = null,
        #[MapQueryParameter] string $scope = 'everyone',
        #[MapQueryParameter] ?string $category = null,
        #[MapQueryParameter] ?string $before = null,
        #[MapQueryParameter] ?string $limit = null,
    ): Response {
        return Json::ok($this->community->feed($me?->id, $scope, $category, Cursor::before($before), Cursor::limit($limit)));
    }

    #[Route('/api/v1/posts', methods: ['POST'])]
    public function create(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $in = $request->getPayload()->all();
        $body = Input::text($in, 'body', 2000);

        return Json::ok($this->community->createPost($me->id, Input::int($in, 'completionId'), Input::int($in, 'journalId'), Input::int($in, 'categoryId'),
            $body, \is_array($in['mediaIds'] ?? null) ? $in['mediaIds'] : null, \is_string($in['visibility'] ?? null) ? $in['visibility'] : null), 201);
    }

    #[Route('/api/v1/posts/{id<\d+>}', methods: ['GET'])]
    public function post(int $id, #[CurrentUser] ?AuthUser $me = null): Response
    {
        return Json::ok($this->community->post($id, $me?->id));
    }

    #[Route('/api/v1/posts/{id<\d+>}', methods: ['DELETE'])]
    public function delete(#[CurrentUser] AuthUser $me, int $id): Response
    {
        $this->community->deletePost($me->id, $id);

        return Json::noContent();
    }

    #[Route('/api/v1/posts/{id<\d+>}/comments', methods: ['GET'])]
    public function comments(int $id, #[CurrentUser] ?AuthUser $me = null): Response
    {
        return Json::ok($this->community->comments($id, $me?->id));
    }

    #[Route('/api/v1/posts/{id<\d+>}/comments', methods: ['POST'])]
    public function comment(#[CurrentUser] AuthUser $me, int $id, Request $request): Response
    {
        $in = $request->getPayload()->all();
        $body = Input::text($in, 'body', 1000, true);

        return Json::ok($this->community->addComment($me->id, $id, $body, Input::int($in, 'parentId')), 201);
    }

    #[Route('/api/v1/comments/{id<\d+>}', methods: ['DELETE'])]
    public function deleteComment(#[CurrentUser] AuthUser $me, int $id): Response
    {
        $this->community->deleteComment($me->id, $id);

        return Json::noContent();
    }

    #[Route('/api/v1/posts/{id<\d+>}/reactions', methods: ['PUT'])]
    public function react(#[CurrentUser] AuthUser $me, int $id, Request $request): Response
    {
        return Json::ok($this->community->react($me->id, $id, Input::text($request->getPayload()->all(), 'type', 20, true)));
    }

    #[Route('/api/v1/posts/{id<\d+>}/reactions', methods: ['DELETE'])]
    public function unreact(#[CurrentUser] AuthUser $me, int $id): Response
    {
        return Json::ok($this->community->unreact($me->id, $id));
    }

    #[Route('/api/v1/users/{username}', methods: ['GET'])]
    public function profile(string $username, #[CurrentUser] ?AuthUser $me = null): Response
    {
        return Json::ok($this->community->profile($username, $me?->id));
    }

    #[Route('/api/v1/users/{username}/posts', methods: ['GET'])]
    public function userPosts(string $username, #[CurrentUser] ?AuthUser $me = null, #[MapQueryParameter] ?string $before = null, #[MapQueryParameter] ?string $limit = null): Response
    {
        return Json::ok($this->community->userPosts($username, $me?->id, Cursor::before($before), Cursor::limit($limit)));
    }

    #[Route('/api/v1/users/{username}/follow', methods: ['POST'])]
    public function follow(#[CurrentUser] AuthUser $me, string $username): Response
    {
        $this->community->follow($me->id, $username);

        return Json::noContent();
    }

    #[Route('/api/v1/users/{username}/follow', methods: ['DELETE'])]
    public function unfollow(#[CurrentUser] AuthUser $me, string $username): Response
    {
        $this->community->unfollow($me->id, $username);

        return Json::noContent();
    }

    #[Route('/api/v1/users/{username}/followers', methods: ['GET'])]
    public function followers(string $username): Response
    {
        return Json::ok($this->community->follows($username, true));
    }

    #[Route('/api/v1/users/{username}/following', methods: ['GET'])]
    public function following(string $username): Response
    {
        return Json::ok($this->community->follows($username, false));
    }

    #[Route('/api/v1/users/{username}/journals', methods: ['GET'])]
    public function userJournals(string $username): Response
    {
        return Json::ok($this->community->journalsOf($this->identity->requireByUsername($username)['id']));
    }

    #[Route('/api/v1/me/journals', methods: ['GET'])]
    public function myJournals(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->community->journalsOf($me->id));
    }

    #[Route('/api/v1/journals', methods: ['POST'])]
    public function createJournal(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $in = $request->getPayload()->all();

        return Json::ok($this->community->createJournal($me->id, Input::text($in, 'title', 80, true), Input::text($in, 'description', 500),
            Input::int($in, 'categoryId')), 201);
    }

    #[Route('/api/v1/journals/{id<\d+>}', methods: ['GET'])]
    public function journal(int $id): Response
    {
        return Json::ok($this->community->journal($id));
    }

    #[Route('/api/v1/journals/{id<\d+>}/posts', methods: ['GET'])]
    public function journalPosts(int $id, #[CurrentUser] ?AuthUser $me = null, #[MapQueryParameter] ?string $before = null, #[MapQueryParameter] ?string $limit = null): Response
    {
        return Json::ok($this->community->journalPosts($id, $me?->id, Cursor::before($before), Cursor::limit($limit)));
    }
}
