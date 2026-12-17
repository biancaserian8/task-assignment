<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\DatasetSource;
use App\Model\Dataset;
use App\Model\Employee;
use App\Model\OptimizationInput;
use App\Model\OptimizationResult;
use App\Model\Task;
use App\Resource\SolutionResource;
use App\Resource\TaskAssignmentResource;

/**
 * Computes both solutions for a dataset: the minimum-cost one and the minimum-makespan one.
 */
final readonly class TaskAssignmentService
{
    public function __construct(private OptimizationService $optimizer)
    {
    }

    public function assign(Dataset $dataset, DatasetSource $source): TaskAssignmentResource
    {
        $totalHours = 0;
        foreach ($dataset->tasks as $task) {
            $totalHours += $task->durationCentiHours;
        }

        // Per task (by position): the positions of the employees skilled enough to do it.
        $eligibleEmployeesPerTask = [];
        $unassignableTaskIds = [];
        foreach ($dataset->tasks as $task) {
            $eligibleEmployees = [];
            foreach ($dataset->employees as $employeeIndex => $employee) {
                if ($employee->isEligibleFor($task)) {
                    $eligibleEmployees[] = $employeeIndex;
                }
            }
            if ([] === $eligibleEmployees) {
                $unassignableTaskIds[] = $task->id;
            }
            $eligibleEmployeesPerTask[] = $eligibleEmployees;
        }

        if ([] !== $unassignableTaskIds) {
            return new TaskAssignmentResource($source, $unassignableTaskIds, self::fromHundredths($totalHours), null, null);
        }

        $durations = array_map(static fn (Task $task) => $task->durationCentiHours, $dataset->tasks);
        $hourlyRates = array_map(static fn (Employee $employee) => $employee->hourlyRateCents, $dataset->employees);

        // Per task: only the eligible employees with the lowest hourly rate.
        $cheapestEmployeesPerTask = array_map(static function (array $eligibleEmployees) use ($hourlyRates): array {
            $lowestRate = min(array_map(static fn (int $employeeIndex) => $hourlyRates[$employeeIndex], $eligibleEmployees));

            return array_values(array_filter(
                $eligibleEmployees,
                static fn (int $employeeIndex) => $hourlyRates[$employeeIndex] === $lowestRate,
            ));
        }, $eligibleEmployeesPerTask);

        $minCost = $this->optimizer->optimize(new OptimizationInput($durations, $cheapestEmployeesPerTask, $hourlyRates));
        $minMakespan = $this->optimizer->optimize(new OptimizationInput($durations, $eligibleEmployeesPerTask, $hourlyRates));

        return new TaskAssignmentResource(
            $source,
            [],
            self::fromHundredths($totalHours),
            $this->solution($dataset, $minCost, withBound: false),
            $this->solution($dataset, $minMakespan, withBound: true),
        );
    }

    private function solution(Dataset $dataset, OptimizationResult $result, bool $withBound): SolutionResource
    {
        $assignments = [];
        $hours = array_fill(0, \count($dataset->employees), 0);
        $cost = array_fill(0, \count($dataset->employees), 0);
        $taskIds = array_fill(0, \count($dataset->employees), []);

        foreach ($dataset->tasks as $taskIndex => $task) {
            $employeeIndex = $result->assignment[$taskIndex];
            $employee = $dataset->employees[$employeeIndex];
            $assignments[] = ['taskId' => $task->id, 'employeeId' => $employee->id];
            $hours[$employeeIndex] += $task->durationCentiHours;
            $cost[$employeeIndex] += $employee->hourlyRateCents * $task->durationCentiHours;
            $taskIds[$employeeIndex][] = $task->id;
        }

        $employees = [];
        foreach ($dataset->employees as $employeeIndex => $employee) {
            $employees[] = [
                'employeeId' => $employee->id,
                'totalAssignedHours' => self::fromHundredths($hours[$employeeIndex]),
                'cost' => self::money($cost[$employeeIndex]),
                'taskIds' => $taskIds[$employeeIndex],
            ];
        }

        return new SolutionResource(
            $assignments,
            self::money($result->cost),
            self::fromHundredths($result->makespan),
            $employees,
            $withBound ? self::fromHundredths($result->lowerBound) : null,
            $withBound ? $result->optimal : null,
        );
    }

    /**
     * Rounds cents × centi-hours to whole cents (half up), then to currency units.
     */
    private static function money(int $centsTimesCentiHours): int|float
    {
        return self::fromHundredths(intdiv($centsTimesCentiHours + 50, 100));
    }

    private static function fromHundredths(int $value): int|float
    {
        return 0 === $value % 100 ? intdiv($value, 100) : $value / 100;
    }
}
