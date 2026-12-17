<?php

namespace App\Character;

use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class CharacterController
{
    public function __construct(private readonly CharacterService $characters)
    {
    }

    #[Route('/api/v1/me/character', methods: ['GET'])]
    public function get(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->characters->get($me->id));
    }

    #[Route('/api/v1/me/character', methods: ['PATCH'])]
    public function update(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $in = $request->getPayload()->all();
        $name = $in['name'] ?? null;
        if (null !== $name && (!\is_string($name) || mb_strlen($name) < 1 || mb_strlen($name) > 30)) {
            throw new ApiException(400, 'validation_failed', 'Name must be 1–30 characters');
        }
        $spec = $in['specializationCategoryId'] ?? null;

        return Json::ok($this->characters->update($me->id, $name, $in['archetype'] ?? null, null === $spec ? null : (int) $spec));
    }

    #[Route('/api/v1/me/unlocks', methods: ['GET'])]
    public function unlocks(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->characters->unlocks($me->id));
    }

    #[Route('/api/v1/me/character/equipment/{slot}', methods: ['PUT'])]
    public function equip(#[CurrentUser] AuthUser $me, string $slot, Request $request): Response
    {
        $key = $request->getPayload()->all()['assetKey'] ?? null;

        return Json::ok($this->characters->equip($me->id, strtoupper($slot), \is_string($key) ? $key : null));
    }

    #[Route('/api/v1/avatar-assets', methods: ['GET'])]
    public function assets(): Response
    {
        return Json::ok($this->characters->assets());
    }
}
