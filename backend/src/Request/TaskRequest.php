<?php

declare(strict_types=1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class TaskRequest
{
    #[Assert\NotNull]
    #[Assert\Positive]
    public int $taskId;

    #[Assert\NotNull]
    #[Assert\Positive]
    public int $skillLevel;

    /** Duration in hours. */
    #[Assert\NotNull]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(10_000)]
    #[Assert\DivisibleBy(0.01)]
    public int|float $estimation;
}
