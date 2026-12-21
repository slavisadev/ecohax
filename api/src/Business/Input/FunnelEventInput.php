<?php

namespace App\Business\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class FunnelEventInput
{
    #[Assert\NotBlank, Assert\Length(max: 40)]
    public string $event = '';
}
