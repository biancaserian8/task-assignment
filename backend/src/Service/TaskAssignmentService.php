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

        $eligibleMasks = [];
        $unassignable = [];
        foreach ($dataset->tasks as $task) {
            $mask = 0;
            foreach ($dataset->employees as $e => $employee) {
                if ($employee->isEligibleFor($task)) {
                    $mask |= 1 << $e;
                }
            }
            if (0 === $mask) {
                $unassignable[] = $task->id;
            }
            $eligibleMasks[] = $mask;
        }

        if ([] !== $unassignable) {
            return new TaskAssignmentResource($source, $unassignable, self::fromHundredths($totalHours), null, null);
        }

        $durations = array_map(static fn (Task $t) => $t->durationCentiHours, $dataset->tasks);
        $rates = array_map(static fn (Employee $e) => $e->hourlyRateCents, $dataset->employees);

        $cheapestMasks = array_map(static function (int $mask) use ($rates): int {
            $cheapest = PHP_INT_MAX;
            foreach ($rates as $e => $rate) {
                if (($mask >> $e) & 1) {
                    $cheapest = min($cheapest, $rate);
                }
            }
            $narrowed = 0;
            foreach ($rates as $e => $rate) {
                if (($mask >> $e) & 1 && $rate === $cheapest) {
                    $narrowed |= 1 << $e;
                }
            }

            return $narrowed;
        }, $eligibleMasks);

        $minCost = $this->optimizer->optimize(new OptimizationInput($durations, $cheapestMasks, $rates));
        $minMakespan = $this->optimizer->optimize(new OptimizationInput($durations, $eligibleMasks, $rates));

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

        foreach ($dataset->tasks as $i => $task) {
            $e = $result->assignment[$i];
            $employee = $dataset->employees[$e];
            $assignments[] = ['taskId' => $task->id, 'employeeId' => $employee->id];
            $hours[$e] += $task->durationCentiHours;
            $cost[$e] += $employee->hourlyRateCents * $task->durationCentiHours;
            $taskIds[$e][] = $task->id;
        }

        $employees = [];
        foreach ($dataset->employees as $e => $employee) {
            $employees[] = [
                'employeeId' => $employee->id,
                'totalAssignedHours' => self::fromHundredths($hours[$e]),
                'cost' => self::money($cost[$e]),
                'taskIds' => $taskIds[$e],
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
