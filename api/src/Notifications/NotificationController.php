<?php

namespace App\Notifications;

use App\Shared\Cursor;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class NotificationController
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    #[Route('/api/v1/notifications', methods: ['GET'])]
    public function list(#[CurrentUser] AuthUser $me, #[MapQueryParameter] ?string $before = null, #[MapQueryParameter] ?string $limit = null): Response
    {
        return Json::ok($this->notifications->list($me->id, Cursor::before($before), Cursor::limit($limit)));
    }

    #[Route('/api/v1/notifications/unread-count', methods: ['GET'])]
    public function unread(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok(['count' => $this->notifications->unread($me->id)]);
    }

    #[Route('/api/v1/notifications/read', methods: ['POST'])]
    public function read(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $ids = '' === $request->getContent() ? null : ($request->getPayload()->all()['ids'] ?? null);
        $this->notifications->markRead($me->id, \is_array($ids) ? $ids : null);

        return Json::noContent();
    }
}
