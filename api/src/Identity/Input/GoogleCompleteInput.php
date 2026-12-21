<?php

namespace App\Identity\Input;

use Symfony\Component\Validator\Constraints as Assert;

/** The fields of RegisterInput that Google does not answer for a new account. */
final class GoogleCompleteInput
{
    #[Assert\NotBlank, Assert\Regex('/^[A-Za-z0-9_]{3,24}$/', message: '3–24 letters, numbers or underscores')]
    public string $username = '';

    #[Assert\Length(max: 40)]
    public ?string $displayName = null;

    #[Assert\IsTrue(message: 'ecohax is currently for adults (18+) only')]
    public bool $adult = false;

    public ?string $timezone = null;
}
