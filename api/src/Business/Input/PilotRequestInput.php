<?php

namespace App\Business\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class PilotRequestInput
{
    #[Assert\NotBlank(message: 'Tell us your name', normalizer: 'trim'), Assert\Length(max: 100)]
    public string $name = '';

    #[Assert\NotBlank(message: 'Add your work email', normalizer: 'trim'), Assert\Email(message: 'That does not look like an email address', normalizer: 'trim'), Assert\Length(max: 254)]
    public string $email = '';

    #[Assert\NotBlank(message: 'Add your company', normalizer: 'trim'), Assert\Length(max: 120)]
    public string $company = '';

    #[Assert\Range(notInRangeMessage: 'Between {{ min }} and {{ max }} people', min: 2, max: 5000)]
    public int $teamSize = 0;

    #[Assert\Date(message: 'Use a date like 2027-02-01')]
    public ?string $preferredStart = null;

    /** Made once per form by the browser, so a double click or a retry cannot save the request twice. */
    #[Assert\Regex('/^[A-Za-z0-9-]{16,64}$/', message: 'Reload the page and try again')]
    public string $requestKey = '';
}
