<?php

namespace App\Catalog;

use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class CatalogController
{
    public function __construct(private readonly CatalogService $catalog)
    {
    }

    #[Route('/api/v1/categories', methods: ['GET'])]
    public function categories(): Response
    {
        return Json::ok($this->catalog->categories(false));
    }

    #[Route('/api/v1/challenges', methods: ['GET'])]
    public function challenges(
        #[MapQueryParameter] ?string $category = null,
        #[MapQueryParameter] ?int $branch = null,
        #[MapQueryParameter] ?string $type = null,
        #[MapQueryParameter] ?bool $starter = null,
        #[MapQueryParameter] ?string $q = null,
    ): Response {
        return Json::ok(array_map(CatalogService::toPublic(...), $this->catalog->search($category, $branch, $type, $starter, $q, false)));
    }

    #[Route('/api/v1/challenges/{id<\d+>}', methods: ['GET'])]
    public function challenge(int $id, #[CurrentUser] ?AuthUser $me = null): Response
    {
        $def = $this->catalog->get($id);
        if ('PUBLISHED' !== $def['status'] && !$me?->isAdmin()) {
            throw ApiException::notFound('Challenge');
        }

        return Json::ok(CatalogService::toPublic($def));
    }
}
