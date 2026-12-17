<?php

namespace App\Shared;

use Symfony\Component\HttpFoundation\Response;

/** A business-rule failure that maps directly to an HTTP problem response. */
final class ApiException extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function notFound(string $what): self
    {
        return new self(Response::HTTP_NOT_FOUND, 'not_found', $what.' not found');
    }

    public static function badRequest(string $code, string $message): self
    {
        return new self(Response::HTTP_BAD_REQUEST, $code, $message);
    }

    public static function unprocessable(string $code, string $message): self
    {
        return new self(Response::HTTP_UNPROCESSABLE_ENTITY, $code, $message);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self(Response::HTTP_CONFLICT, $code, $message);
    }

    public static function forbidden(string $message): self
    {
        return new self(Response::HTTP_FORBIDDEN, 'forbidden', $message);
    }
}
