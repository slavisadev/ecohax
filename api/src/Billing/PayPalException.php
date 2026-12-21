<?php

namespace App\Billing;

/** PayPal could not be reached or refused a request. `error` is PayPal's error name when there is one. */
final class PayPalException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly string $error = '', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
