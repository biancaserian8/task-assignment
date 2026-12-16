<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Employee
{
    /**
     * @param int $hourlyRateCents hourly rate in cents, so money stays exact
     */
    public function __construct(
        public int $id,
        public int $skillLevel,
        public int $hourlyRateCents,
    ) {
    }

    public function isEligibleFor(Task $task): bool
    {
        return $this->skillLevel >= $task->skillLevel;
    }
}
