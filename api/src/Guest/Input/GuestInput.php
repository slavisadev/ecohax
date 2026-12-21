<?php

namespace App\Guest\Input;

final class GuestInput
{
    /** True for an account that has already played a little; false starts at onboarding. */
    public bool $played = false;

    public ?string $timezone = null;
}
