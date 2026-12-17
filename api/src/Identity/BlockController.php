<?php

namespace App\Identity;

use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class BlockController
{
    public function __construct(private readonly Connection $db, private readonly IdentityService $identity)
    {
    }

    #[Route('/api/v1/users/{id<\d+>}/block', methods: ['POST'])]
    public function block(#[CurrentUser] AuthUser $me, int $id): Response
    {
        if ($id === $me->id) {
            throw ApiException::badRequest('self_block', 'You cannot block yourself');
        }
        $this->identity->summary($id) ?? throw ApiException::notFound('User');
        $this->db->executeStatement('insert into user_blocks (blocker_id, blocked_id) values (?, ?) on conflict do nothing', [$me->id, $id]);
        // Blocking also removes follows in both directions.
        $this->db->executeStatement(
            'delete from follows where (follower_id = :a and followed_id = :b) or (follower_id = :b and followed_id = :a)',
            ['a' => $me->id, 'b' => $id]);

        return Json::noContent();
    }

    #[Route('/api/v1/users/{id<\d+>}/block', methods: ['DELETE'])]
    public function unblock(#[CurrentUser] AuthUser $me, int $id): Response
    {
        $this->db->executeStatement('delete from user_blocks where blocker_id = ? and blocked_id = ?', [$me->id, $id]);

        return Json::noContent();
    }

    #[Route('/api/v1/me/blocks', methods: ['GET'])]
    public function blocks(#[CurrentUser] AuthUser $me): Response
    {
        $ids = array_map('intval', $this->db->fetchFirstColumn(
            'select blocked_id from user_blocks where blocker_id = ? order by created_at desc', [$me->id]));
        $map = $this->identity->summaries($ids);

        return Json::ok(array_values(array_filter(array_map(fn ($id) => $map[$id] ?? null, $ids))));
    }
}
