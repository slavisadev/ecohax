<?php

namespace App\Shared\Http;

use App\Shared\ApiException;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** Renders every API error as a problem detail. Runs after the transaction listener has rolled back. */
#[AsEventListener(KernelEvents::EXCEPTION, priority: -10)]
final class ExceptionListener
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }
        $e = $event->getThrowable();
        $path = $request->getPathInfo();

        $response = match (true) {
            $e instanceof ApiException => Problem::response($e->status, $e->errorCode, $e->getMessage(), $path),
            $e instanceof AccessDeniedException => Problem::response(403, 'forbidden', 'You are not allowed to do that', $path),
            $e instanceof ConstraintViolationException => $this->conflict($e, $path),
            $e instanceof HttpExceptionInterface => $this->http($e, $path),
            default => null,
        };
        if (null === $response) {
            $this->logger->error('Unhandled API error', ['exception' => $e]);
            $response = Problem::response(500, 'internal_error', 'Something went wrong on our side', $path);
        }
        $event->setResponse($response);
    }

    private function conflict(\Throwable $e, string $path)
    {
        $this->logger->debug('Integrity violation', ['exception' => $e]);

        return Problem::response(409, 'conflict', 'That conflicts with existing data', $path);
    }

    private function http(HttpExceptionInterface $e, string $path)
    {
        $previous = $e instanceof \Throwable ? $e->getPrevious() : null;
        if ($previous instanceof ValidationFailedException) {
            return Problem::response(400, 'validation_failed', 'Some fields are invalid', $path,
                ['fields' => self::fields($previous->getViolations())]);
        }
        $status = $e->getStatusCode();

        return match ($status) {
            400, 415, 422 => Problem::response(400, 'malformed_request', 'The request could not be read', $path),
            404 => Problem::response(404, 'not_found', 'Not found', $path),
            405 => Problem::response(405, 'method_not_allowed', 'Method not allowed', $path),
            default => Problem::response($status, 'error', $e instanceof \Throwable ? $e->getMessage() : 'Error', $path),
        };
    }

    private static function fields(ConstraintViolationListInterface $violations): array|\stdClass
    {
        $fields = [];
        foreach ($violations as $v) {
            $fields[$v->getPropertyPath()] ??= $v->getMessage();
        }

        return [] === $fields ? new \stdClass() : $fields;
    }
}
