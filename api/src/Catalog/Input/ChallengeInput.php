<?php

namespace App\Catalog\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class ChallengeInput
{
    #[Assert\NotBlank, Assert\Regex('/^[a-z0-9-]{3,60}$/')]
    public string $slug = '';

    #[Assert\NotNull]
    public ?int $branchId = null;

    #[Assert\NotBlank, Assert\Length(max: 80)]
    public string $title = '';

    #[Assert\NotBlank, Assert\Length(max: 200)]
    public string $summary = '';

    #[Assert\NotBlank, Assert\Length(max: 2000)]
    public string $description = '';

    #[Assert\NotBlank]
    public string $type = '';

    #[Assert\NotBlank]
    public string $difficulty = '';

    #[Assert\Range(min: 1, max: 1000)]
    public int $xpReward = 0;

    #[Assert\NotBlank]
    public string $verificationPolicy = '';

    #[Assert\NotBlank, Assert\Choice(choices: ['DRAFT', 'PUBLISHED', 'ARCHIVED'])]
    public string $status = '';

    #[Assert\Range(min: 1, max: 100)]
    public int $minLevel = 0;

    #[Assert\Range(min: 1, max: 1000)]
    public int $targetCount = 0;

    #[Assert\Length(max: 20)]
    public ?string $unit = null;

    /** @var list<array{q: string, options: list<string>, answer: int}>|null */
    public ?array $quiz = null;

    #[Assert\Length(max: 500)]
    public ?string $localNote = null;

    public bool $starter = false;

    /** @var list<string>|null */
    #[Assert\All([new Assert\NotBlank(), new Assert\Type('string')])]
    public ?array $steps = null;

    /** @var list<int>|null */
    #[Assert\All([new Assert\Type('integer')])]
    public ?array $prerequisiteIds = null;
}
