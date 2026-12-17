<?php

namespace App\Identity\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class ProfileInput
{
    #[Assert\Length(min: 1, max: 40)]
    public ?string $displayName = null;

    #[Assert\Length(max: 280)]
    public ?string $bio = null;

    #[Assert\Regex('/^[A-Z]{2}$/')]
    public ?string $country = null;

    #[Assert\Length(max: 10)]
    public ?string $locale = null;

    public ?string $timezone = null;

    #[Assert\Choice(choices: ['PUBLIC', 'PRIVATE'])]
    public ?string $visibility = null;
}
