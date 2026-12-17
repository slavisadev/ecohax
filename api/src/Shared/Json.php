<?php

namespace App\Shared;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class Json
{
    public const int FLAGS = \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR;

    public static function ok(mixed $data, int $status = Response::HTTP_OK): JsonResponse
    {
        $response = new JsonResponse(null, $status);
        $response->setEncodingOptions(self::FLAGS);

        return $response->setData($data);
    }

    public static function noContent(): Response
    {
        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    public static function encode(mixed $data): string
    {
        return json_encode($data, self::FLAGS);
    }

    /** Decodes a JSON object column; empty objects stay objects when encoded again. */
    public static function decodeObject(?string $json): array|\stdClass
    {
        $data = null === $json ? [] : json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return [] === $data ? new \stdClass() : $data;
    }

    /** @param array<array-key, mixed> $map */
    public static function map(array $map): array|\stdClass
    {
        return [] === $map ? new \stdClass() : $map;
    }
}
