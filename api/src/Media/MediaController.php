<?php

namespace App\Media;

use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class MediaController
{
    public function __construct(private readonly MediaService $media)
    {
    }

    #[Route('/api/v1/media/upload-intents', methods: ['POST'])]
    public function intent(#[CurrentUser] AuthUser $me, Request $request): Response
    {
        $in = $request->getPayload()->all();
        foreach (['purpose', 'contentType'] as $f) {
            if (!\is_string($in[$f] ?? null) || '' === trim($in[$f])) {
                throw new ApiException(400, 'validation_failed', $f.' is required');
            }
        }

        return Json::ok($this->media->createIntent($me->id, $in['purpose'], $in['contentType'], (int) ($in['size'] ?? 0)), 201);
    }

    #[Route('/api/v1/media/{id<\d+>}/content', methods: ['PUT'])]
    public function content(#[CurrentUser] AuthUser $me, int $id, Request $request): Response
    {
        $this->media->storeContent($me->id, $id, $request->getContent(true));

        return Json::noContent();
    }

    #[Route('/api/v1/media/{id<\d+>}/finalize', methods: ['POST'])]
    public function finalize(#[CurrentUser] AuthUser $me, int $id): Response
    {
        return Json::ok($this->media->finalizeUpload($me->id, $id));
    }

    #[Route('/api/v1/media/{id<\d+>}', methods: ['GET'])]
    public function full(int $id, #[CurrentUser] ?AuthUser $me = null): Response
    {
        return self::serve($this->media->content($id, false, $me));
    }

    #[Route('/api/v1/media/{id<\d+>}/thumb', methods: ['GET'])]
    public function thumb(int $id, #[CurrentUser] ?AuthUser $me = null): Response
    {
        return self::serve($this->media->content($id, true, $me));
    }

    private static function serve(array $c): Response
    {
        return new Response($c['data'], 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => $c['public'] ? 'max-age=2592000, public' : 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
