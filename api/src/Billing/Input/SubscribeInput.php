<?php

namespace App\Billing\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class SubscribeInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 40)]
    public string $plan = '';
}
