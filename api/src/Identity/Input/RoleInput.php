<?php

namespace App\Identity\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class RoleInput
{
    #[Assert\NotBlank]
    public string $role = '';
}
