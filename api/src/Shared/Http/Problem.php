<?php

namespace App\Shared\Http;

use App\Shared\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** RFC 9457 problem details with a stable "code" property, as the web client reads them. */
final class Problem
{
    public static function response(int $status, string $code, string $detail, ?string $instance = null, array $extra = []): JsonResponse
    {
        $body = [
            'type' => 'about:blank',
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'detail' => $detail,
        ];
        if (null !== $instance) {
            $body['instance'] = $instance;
        }
        $body['code'] = $code;
        $response = Json::ok($body + $extra, $status);
        $response->headers->set('Content-Type', 'application/problem+json');

        return $response;
    }
}
