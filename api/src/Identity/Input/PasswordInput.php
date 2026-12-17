<?php

namespace App\Identity\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class PasswordInput
{
    #[Assert\NotBlank]
    public string $password = '';
}
