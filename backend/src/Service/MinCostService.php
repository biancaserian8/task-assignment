<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\OptimizationInput;
use App\Model\OptimizationResult;

/**
 * Finds the cheapest assignment, and among those the one with the lowest makespan.
 *
 * Employees have no hour limit, so the cheapest assignment gives each task to its cheapest
 * eligible employee. When several employees share that rate, the cost is the same whichever
 * of them gets the task, so MinMakespanService chooses among them to spread the work.
 */
final readonly class MinCostService
{
    public function __construct(private MinMakespanService $minMakespan)
    {
    }

    public function solve(OptimizationInput $input): OptimizationResult
    {
        $cheapestEmployeesPerTask = [];
        foreach ($input->allowedEmployees as $eligibleEmployees) {
            $cheapestEmployeesPerTask[] = $this->cheapestEmployees($eligibleEmployees, $input->hourlyRates);
        }

        return $this->minMakespan->solve(
            new OptimizationInput($input->durations, $cheapestEmployeesPerTask, $input->hourlyRates),
        );
    }

    /**
     * @param list<int> $eligibleEmployees employee positions
     * @param list<int> $hourlyRates       per employee, in cents
     *
     * @return list<int> the eligible employees with the lowest hourly rate
     */
    private function cheapestEmployees(array $eligibleEmployees, array $hourlyRates): array
    {
        $lowestRate = min(array_map(static fn (int $employeeIndex) => $hourlyRates[$employeeIndex], $eligibleEmployees));

        return array_values(array_filter(
            $eligibleEmployees,
            static fn (int $employeeIndex) => $hourlyRates[$employeeIndex] === $lowestRate,
        ));
    }
}
