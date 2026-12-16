<?php

declare(strict_types=1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class EmployeeRequest
{
    #[Assert\NotNull]
    #[Assert\Positive]
    public int $employeeId;

    #[Assert\NotNull]
    #[Assert\Positive]
    public int $skillLevel;

    #[Assert\NotNull]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(1_000_000)]
    #[Assert\DivisibleBy(0.01)]
    public int|float $hourlyRate;
}
