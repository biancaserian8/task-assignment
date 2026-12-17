<?php

declare(strict_types=1);

namespace App\Model;

/**
 * Integer-only view of a dataset for the OptimizationService. Tasks and employees are addressed
 * by position, not by ID. Each task carries the list of employees it may be assigned to, which
 * lets one optimization serve both variants: the cost variant keeps only the cheapest eligible
 * employees of each task.
 */
final readonly class OptimizationInput
{
    /**
     * @param list<int>       $durations         per task, in centi-hours
     * @param list<list<int>> $allowedEmployees  per task, the positions of the employees who may take it, ascending
     * @param list<int>       $hourlyRates       per employee, in cents
     */
    public function __construct(
        public array $durations,
        public array $allowedEmployees,
        public array $hourlyRates,
    ) {
        foreach ($allowedEmployees as $employeesOfTask) {
            if ([] === $employeesOfTask) {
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
