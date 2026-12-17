<?php

namespace App\Identity\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class RegisterInput
{
    #[Assert\NotBlank, Assert\Email, Assert\Length(max: 254)]
    public string $email = '';

    #[Assert\NotBlank, Assert\Regex('/^[A-Za-z0-9_]{3,24}$/', message: '3–24 letters, numbers or underscores')]
    public string $username = '';

    #[Assert\NotBlank, Assert\Length(min: 10, max: 200, minMessage: 'At least 10 characters')]
    public string $password = '';

    #[Assert\Length(max: 40)]
    public ?string $displayName = null;

    #[Assert\IsTrue(message: 'EcoQuest is currently for adults (18+) only')]
    public bool $adult = false;

    public ?string $timezone = null;
}
