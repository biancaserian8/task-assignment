<?php

declare(strict_types=1);

namespace App\Model;

/**
 * Integer-only view of a dataset for the OptimizationService. Tasks and employees are addressed
 * by position, not by ID. Each task carries a bitmask of the employees it may be assigned to,
 * which lets one optimization serve both variants: the cost variant narrows each mask to the
 * cheapest eligible employees.
 */
final readonly class OptimizationInput
{
    public const int MAX_EMPLOYEES = 62;

    /**
     * @param list<int> $durations    per task, in centi-hours
     * @param list<int> $allowedMasks per task, bit e set when employee e may take the task
     * @param list<int> $hourlyRates  per employee, in cents
     */
    public function __construct(
        public array $durations,
        public array $allowedMasks,
        public array $hourlyRates,
    ) {
        if (\count($hourlyRates) > self::MAX_EMPLOYEES) {
            throw new \InvalidArgumentException('Too many employees for a bitmask.');
        }
        foreach ($allowedMasks as $mask) {
            if (0 === $mask) {
                throw new \InvalidArgumentException('Every task needs at least one allowed employee.');
            }
        }
    }

    public function taskCount(): int
    {
        return \count($this->durations);
    }

    public function employeeCount(): int
    {
        return \count($this->hourlyRates);
    }
}
