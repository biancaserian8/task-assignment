<?php

declare(strict_types=1);

namespace App\Model;

/**
 * The answer of MinMakespanService or MinCostService, by position. TaskAssignmentService turns it into IDs.
 */
final readonly class OptimizationResult
{
    /**
     * @param array<int, int> $assignment employee index per task index
     * @param int             $makespan   in centi-hours
     * @param int             $cost       in cents × centi-hours (exact; divide by 10 000 for money)
     * @param int             $lowerBound in centi-hours; no assignment has a smaller makespan
     * @param bool            $optimal    true when the makespan is proven minimal
     */
    public function __construct(
        public array $assignment,
        public int $makespan,
        public int $cost,
        public int $lowerBound,
        public bool $optimal,
    ) {
    }
}
