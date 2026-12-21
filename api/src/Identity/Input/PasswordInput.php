<?php

namespace App\Identity\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class PasswordInput
{
    /** Empty for an account that signs in with Google only (see IdentityService::deleteAccount). */
    #[Assert\Length(max: 200)]
    public string $password = '';
}
