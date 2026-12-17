<?php

namespace App\Identity;

use App\Identity\Input\RoleInput;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use App\Shared\Time;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/v1/admin/users')]
final class AdminUserController
{
    public function __construct(private readonly Connection $db, private readonly IdentityService $identity)
    {
    }

    #[Route('', methods: ['GET'])]
    public function list(#[MapQueryParameter] string $q = ''): Response
    {
        $rows = $this->db->fetchAllAssociative(
            "select u.id, u.username, u.email, p.display_name, u.role, u.status, u.created_at
             from users u join user_profiles p on p.user_id = u.id
             where u.status <> 'DELETED' and (:q = '' or u.username ilike :like or u.email ilike :like)
             order by u.id desc limit 100",
            ['q' => $q, 'like' => '%'.$q.'%']);

        return Json::ok(array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'username' => $r['username'],
            'email' => $r['email'],
            'displayName' => $r['display_name'],
            'role' => $r['role'],
            'status' => $r['status'],
            'createdAt' => Time::iso($r['created_at']),
        ], $rows));
    }

    #[Route('/{id<\d+>}/role', methods: ['PUT'])]
    public function role(#[CurrentUser] AuthUser $me, int $id, #[MapRequestPayload] RoleInput $in): Response
    {
        $this->identity->setRole($id, $in->role, $me->id);

        return Json::noContent();
    }

    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(#[CurrentUser] AuthUser $me, int $id): Response
    {
        $this->identity->deleteAccountAsAdmin($id, $me->id);

        return Json::noContent();
    }
}
