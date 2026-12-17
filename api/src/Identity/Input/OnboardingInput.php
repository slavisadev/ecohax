<?php

namespace App\Identity\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class OnboardingInput
{
    public ?array $lifestyle = null;

    /** @var list<string> */
    #[Assert\NotNull, Assert\Count(min: 1, max: 3), Assert\All([new Assert\NotBlank(), new Assert\Type('string')])]
    public ?array $starterCategories = null;
}
