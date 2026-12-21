<?php

namespace App\Identity;

/** A Google sign-in that cannot continue. The code is shown to the web app as /login?error=<code>. */
final class GoogleFailure extends \RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
