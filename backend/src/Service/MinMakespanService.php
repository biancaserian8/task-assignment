<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\OptimizationInput;
use App\Model\OptimizationResult;

/**
 * Finds the assignment with the lowest makespan, and among those the cheapest. See docs/adr/0001.
 *
 * 1. First assignment: most constrained task first, longest first, to the least-loaded allowed employee.
 * 2. Local search: moves and swaps that improve (makespan, employees at makespan, cost).
 * 3. Lower bound check: stop if the makespan equals the lower bound.
 * 4. Depth-first branch-and-bound on makespan, then on cost under the best makespan.
 *
 * Both searches stop after a fixed number of steps, never after a time limit,
 * so identical inputs always give identical output.
 */
final class MinMakespanService
{
    private const int MAX_MAKESPAN_SEARCH_STEPS = 100_000;
    private const int MAX_COST_SEARCH_STEPS = 25_000;
    private const int MAX_LOCAL_SEARCH_PASSES = 200;

    /** @var list<int> */
    private array $durations;
    /** @var list<int> */
    private array $rates;
    private int $taskCount;
    private int $employeeCount;
    private int $granularity;

    /** @var list<list<int>> allowed employee indices per task, ascending */
    private array $allowed;
    /** @var list<array<int, true>> per task, the allowed employee indices as keys, for a quick "may this employee take it?" */
    private array $isAllowed;
    /** @var list<list<int>> allowed employee indices per task, cheapest first, then ascending */
    private array $allowedByRate;
    /** @var list<int> task indices in search order */
    private array $order;

    /** @var list<list<int>> the employee indices of each employee group, ascending */
    private array $employeeGroups;
    /** @var list<int> employees per employee group */
    private array $employeeGroupSizes;
    /** @var list<list<int>> employee group indices per task (the groups the task must stay inside) */
    private array $groupsThatMustDoTask;
    /** @var list<list<int>> employee group indices per employee */
    private array $groupsOfEmployee;
    /** @var list<string> employees allowed for the same tasks with the same load are interchangeable for makespan */
    private array $signatures;
    /** @var list<string> the makespan signature plus the hourly rate: employees interchangeable for cost too */
    private array $costSignatures;

    // Search state.
    /** @var list<int> */
    private array $loads;
    /** @var list<int> */
    private array $current;
    /** @var list<int> */
    private array $groupAssignedHours;
    /** @var list<int> */
    private array $groupUnassignedHours;
    private int $steps;
    private int $maxSteps;
    private bool $stepLimitReached;
    private int $bestMakespan;
    private int $bestCost;
    /** @var array<int, int> employee index per task index */
    private array $bestAssignment;
    private int $lowerBound;
    private int $costLowerBound;
    private int $costCap;
    private int $currentCost;
    /** @var list<int> cheapest possible cost of order[k..] */
    private array $suffixMinCost;

    public function solve(OptimizationInput $input): OptimizationResult
    {
        if (0 === $input->taskCount()) {
            return new OptimizationResult([], 0, 0, 0, true);
        }

        $this->initialise($input);

        $this->lowerBound = $this->computeLowerBound();

        $assignment = $this->buildFirstAssignment();
        $this->localSearch($assignment);
        $this->bestAssignment = $assignment;
        $this->bestMakespan = $this->makespanOf($assignment);
        $this->bestCost = $this->costOf($assignment);

        $optimal = $this->bestMakespan === $this->lowerBound;
        if (!$optimal) {
            $optimal = $this->searchMakespan();
        }
        $this->searchCost();

        return new OptimizationResult(
            $this->bestAssignment,
            $this->bestMakespan,
            $this->bestCost,
            $this->lowerBound,
            $optimal,
        );
    }

    private function initialise(OptimizationInput $input): void
    {
        $this->durations = $input->durations;
        $this->rates = $input->hourlyRates;
        $this->taskCount = $input->taskCount();
        $this->employeeCount = $input->employeeCount();

        $this->granularity = 0;
        foreach ($this->durations as $taskDuration) {
            $this->granularity = self::gcd($this->granularity, $taskDuration);
        }
        $this->granularity = max(1, $this->granularity);

        $this->allowed = [];
        $this->isAllowed = [];
        $this->allowedByRate = [];
        foreach ($input->allowedEmployees as $employeesOfTask) {
            sort($employeesOfTask);
            $this->allowed[] = $employeesOfTask;
            $this->isAllowed[] = array_fill_keys($employeesOfTask, true);
            usort($employeesOfTask, fn (int $a, int $b) => [$this->rates[$a], $a] <=> [$this->rates[$b], $b]);
            $this->allowedByRate[] = $employeesOfTask;
        }

        // Most constrained first, then longest first, then by task index.
        $this->order = range(0, $this->taskCount - 1);
        usort($this->order, fn (int $a, int $b) => [\count($this->allowed[$a]), $this->durations[$b], $a]
            <=> [\count($this->allowed[$b]), $this->durations[$a], $b]);

        // Employee groups: every distinct list of allowed employees, plus every employee allowed for some task.
        // Keyed by the list written as text, so that identical lists are kept once.
        $sets = [];
        $everyAllowedEmployee = [];
        foreach ($this->allowed as $employeesOfTask) {
            $sets[implode(',', $employeesOfTask)] = $employeesOfTask;
            $everyAllowedEmployee = array_merge($everyAllowedEmployee, $employeesOfTask);
        }
        $everyAllowedEmployee = array_values(array_unique($everyAllowedEmployee));
        sort($everyAllowedEmployee);
        $sets[implode(',', $everyAllowedEmployee)] = $everyAllowedEmployee;
        $this->employeeGroups = array_values($sets);
        $this->employeeGroupSizes = array_map(\count(...), $this->employeeGroups);

        $this->groupsThatMustDoTask = [];
        foreach ($this->allowed as $employeesOfTask) {
            $list = [];
            foreach ($this->employeeGroups as $s => $set) {
                if (self::isSubset($employeesOfTask, $set)) {
                    $list[] = $s;
                }
            }
            $this->groupsThatMustDoTask[] = $list;
        }

        $this->groupsOfEmployee = [];
        $this->signatures = [];
        $this->costSignatures = [];
        for ($employeeIndex = 0; $employeeIndex < $this->employeeCount; ++$employeeIndex) {
            $list = [];
            foreach ($this->employeeGroups as $s => $set) {
                if (\in_array($employeeIndex, $set, true)) {
                    $list[] = $s;
                }
            }
            $this->groupsOfEmployee[] = $list;

            // One character per task: "1" when employee $employeeIndex may take it.
            $signature = '';
            foreach ($this->isAllowed as $allowedForTask) {
                $signature .= isset($allowedForTask[$employeeIndex]) ? '1' : '0';
            }
            $this->signatures[] = $signature;
            $this->costSignatures[] = $signature.'|'.$this->rates[$employeeIndex];
        }
    }

    /**
     * The largest of:
     *  - the longest task;
     *  - for every employee group S: the work that only S can do, divided over |S|;
     *  - for every employee group S: the two smallest of the |S|+1 longest tasks only S can do,
     *    because two of those tasks must share an employee.
     * Rounded up to the granularity, because every load is a multiple of it.
     */
    private function computeLowerBound(): int
    {
        $bound = max($this->durations);
        foreach ($this->employeeGroups as $s => $set) {
            $size = $this->employeeGroupSizes[$s];
            $durationsOnlyGroupCanDo = [];
            foreach ($this->groupsThatMustDoTask as $taskIndex => $setsOfThisTask) {
                if (\in_array($s, $setsOfThisTask, true)) {
                    $durationsOnlyGroupCanDo[] = $this->durations[$taskIndex];
                }
            }
            $totalHoursOnlyGroupCanDo = array_sum($durationsOnlyGroupCanDo);
            $bound = max($bound, $this->roundUp(intdiv($totalHoursOnlyGroupCanDo + $size - 1, $size)));

            if (\count($durationsOnlyGroupCanDo) > $size) {
                rsort($durationsOnlyGroupCanDo);
                $bound = max($bound, $durationsOnlyGroupCanDo[$size - 1] + $durationsOnlyGroupCanDo[$size]);
            }
        }

        return $this->roundUp($bound);
    }

    /**
     * @return array<int, int>
     */
    private function buildFirstAssignment(): array
    {
        $loads = array_fill(0, $this->employeeCount, 0);
        $assignment = array_fill(0, $this->taskCount, -1);
        foreach ($this->order as $taskIndex) {
            $best = -1;
            foreach ($this->allowed[$taskIndex] as $employeeIndex) {
                if (-1 === $best
                    || $loads[$employeeIndex] < $loads[$best]
                    || ($loads[$employeeIndex] === $loads[$best] && $this->rates[$employeeIndex] < $this->rates[$best])) {
                    $best = $employeeIndex;
                }
            }
            $assignment[$taskIndex] = $best;
            $loads[$best] += $this->durations[$taskIndex];
        }

        return $assignment;
    }

    /**
     * Accepts a move or swap only if it improves (makespan, employees at makespan, cost),
     * so it always terminates; the pass limit is a safety net.
     *
     * @param array<int, int> $assignment
     */
    private function localSearch(array &$assignment): void
    {
        $loads = $this->loadsOf($assignment);
        [$makespan, $atMakespan] = self::peak($loads);

        // Returns the new count of employees at the makespan, or null if the change is not an improvement.
        $evaluate = static function (
            int $employeeIndex,
            int $newEmployeeLoad,
            int $otherEmployeeIndex,
            int $newOtherEmployeeLoad,
            int $costDelta,
        ) use (&$loads, &$makespan, &$atMakespan): ?int {
            if ($newEmployeeLoad > $makespan || $newOtherEmployeeLoad > $makespan) {
                return null;
            }
            $count = $atMakespan
                - (int) ($loads[$employeeIndex] === $makespan) - (int) ($loads[$otherEmployeeIndex] === $makespan)
                + (int) ($newEmployeeLoad === $makespan) + (int) ($newOtherEmployeeLoad === $makespan);
            if ($count < $atMakespan || ($count === $atMakespan && $costDelta < 0)) {
                return $count;
            }

            return null;
        };
        $apply = static function (
            int $employeeIndex,
            int $newEmployeeLoad,
            int $otherEmployeeIndex,
            int $newOtherEmployeeLoad,
            int $count,
        ) use (&$loads, &$makespan, &$atMakespan): void {
            $loads[$employeeIndex] = $newEmployeeLoad;
            $loads[$otherEmployeeIndex] = $newOtherEmployeeLoad;
            if (0 === $count) {
                [$makespan, $atMakespan] = self::peak($loads);
            } else {
                $atMakespan = $count;
            }
        };

        for ($pass = 0; $pass < self::MAX_LOCAL_SEARCH_PASSES; ++$pass) {
            $improved = false;

            for ($taskIndex = 0; $taskIndex < $this->taskCount; ++$taskIndex) {
                $from = $assignment[$taskIndex];
                $taskDuration = $this->durations[$taskIndex];
                foreach ($this->allowed[$taskIndex] as $to) {
                    if ($to === $from) {
                        continue;
                    }
                    $count = $evaluate($from, $loads[$from] - $taskDuration, $to, $loads[$to] + $taskDuration, ($this->rates[$to] - $this->rates[$from]) * $taskDuration);
                    if (null !== $count) {
                        $apply($from, $loads[$from] - $taskDuration, $to, $loads[$to] + $taskDuration, $count);
                        $assignment[$taskIndex] = $to;
                        $from = $to;
                        $improved = true;
                    }
                }
            }

            for ($taskIndex = 0; $taskIndex < $this->taskCount; ++$taskIndex) {
                for ($otherTaskIndex = $taskIndex + 1; $otherTaskIndex < $this->taskCount; ++$otherTaskIndex) {
                    $employeeIndex = $assignment[$taskIndex];
                    $otherEmployeeIndex = $assignment[$otherTaskIndex];
                    if ($employeeIndex === $otherEmployeeIndex
                        || !isset($this->isAllowed[$taskIndex][$otherEmployeeIndex])
                        || !isset($this->isAllowed[$otherTaskIndex][$employeeIndex])) {
                        continue;
                    }
                    $taskDuration = $this->durations[$taskIndex];
                    $otherTaskDuration = $this->durations[$otherTaskIndex];
                    $costDelta = ($this->rates[$otherEmployeeIndex] - $this->rates[$employeeIndex]) * $taskDuration
                        + ($this->rates[$employeeIndex] - $this->rates[$otherEmployeeIndex]) * $otherTaskDuration;
                    $newEmployeeLoad = $loads[$employeeIndex] - $taskDuration + $otherTaskDuration;
                    $newOtherEmployeeLoad = $loads[$otherEmployeeIndex] - $otherTaskDuration + $taskDuration;
                    $count = $evaluate($employeeIndex, $newEmployeeLoad, $otherEmployeeIndex, $newOtherEmployeeLoad, $costDelta);
                    if (null !== $count) {
                        $apply($employeeIndex, $newEmployeeLoad, $otherEmployeeIndex, $newOtherEmployeeLoad, $count);
                        $assignment[$taskIndex] = $otherEmployeeIndex;
                        $assignment[$otherTaskIndex] = $employeeIndex;
                        $improved = true;
                    }
                }
            }

            if (!$improved) {
                return;
            }
        }
    }

    /**
     * Returns true when the best makespan is proven optimal.
     */
    private function searchMakespan(): bool
    {
        $this->resetSearch(self::MAX_MAKESPAN_SEARCH_STEPS);
        $this->findLowerMakespanFrom(0);

        return !$this->stepLimitReached || $this->bestMakespan === $this->lowerBound;
    }

    private function findLowerMakespanFrom(int $placedTaskCount): void
    {
        if (++$this->steps > $this->maxSteps) {
            $this->stepLimitReached = true;

            return;
        }
        if ($placedTaskCount === $this->taskCount) {
            // Loads placed before the best improved can exceed the new limit, so check again.
            $makespan = max($this->loads);
            if ($makespan < $this->bestMakespan) {
                $this->bestMakespan = $makespan;
                $this->bestAssignment = $this->current;
                $this->bestCost = $this->costOf($this->current);
            }

            return;
        }

        $taskIndex = $this->order[$placedTaskCount];
        $taskDuration = $this->durations[$taskIndex];

        // Least-loaded first, then lowest index. The key is load × employeeCount + index, so a plain
        // integer sort gives that order, and the remainder of the division gives the index back.
        $keys = [];
        foreach ($this->allowed[$taskIndex] as $employeeIndex) {
            $keys[] = $this->loads[$employeeIndex] * $this->employeeCount + $employeeIndex;
        }
        sort($keys);

        $tried = [];
        foreach ($keys as $key) {
            $employeeIndex = $key % $this->employeeCount;
            $limit = $this->bestMakespan - $this->granularity;
            if ($this->loads[$employeeIndex] + $taskDuration > $limit) {
                break;
            }
            $symmetryKey = $this->signatures[$employeeIndex].'@'.$this->loads[$employeeIndex];
            if (isset($tried[$symmetryKey])) {
                continue;
            }
            $tried[$symmetryKey] = true;

            $this->place($taskIndex, $employeeIndex);
            if ($this->groupsCanFinishWithin($limit)) {
                $this->findLowerMakespanFrom($placedTaskCount + 1);
            }
            $this->unplace($taskIndex, $employeeIndex);

            if ($this->stepLimitReached || $this->bestMakespan === $this->lowerBound) {
                return;
            }
        }
    }

    /**
     * Lowers the cost without raising the makespan above the best one found.
     */
    private function searchCost(): void
    {
        $this->costLowerBound = 0;
        $this->suffixMinCost = array_fill(0, $this->taskCount + 1, 0);
        for ($k = $this->taskCount - 1; $k >= 0; --$k) {
            $taskIndex = $this->order[$k];
            $cheapest = PHP_INT_MAX;
            foreach ($this->allowed[$taskIndex] as $employeeIndex) {
                $cheapest = min($cheapest, $this->rates[$employeeIndex]);
            }
            $this->suffixMinCost[$k] = $this->suffixMinCost[$k + 1] + $cheapest * $this->durations[$taskIndex];
        }
        $this->costLowerBound = $this->suffixMinCost[0];
        if ($this->bestCost === $this->costLowerBound) {
            return;
        }

        $this->resetSearch(self::MAX_COST_SEARCH_STEPS);
        $this->costCap = $this->bestMakespan;
        $this->currentCost = 0;
        $this->findLowerCostFrom(0);
    }

    private function findLowerCostFrom(int $placedTaskCount): void
    {
        if (++$this->steps > $this->maxSteps) {
            $this->stepLimitReached = true;

            return;
        }
        if ($placedTaskCount === $this->taskCount) {
            $this->bestCost = $this->currentCost;
            $this->bestAssignment = $this->current;

            return;
        }

        $taskIndex = $this->order[$placedTaskCount];
        $taskDuration = $this->durations[$taskIndex];

        $tried = [];
        foreach ($this->allowedByRate[$taskIndex] as $employeeIndex) {
            $cost = $this->rates[$employeeIndex] * $taskDuration;
            if ($this->currentCost + $cost + $this->suffixMinCost[$placedTaskCount + 1] >= $this->bestCost) {
                break;
            }
            if ($this->loads[$employeeIndex] + $taskDuration > $this->costCap) {
                continue;
            }
            $symmetryKey = $this->costSignatures[$employeeIndex].'@'.$this->loads[$employeeIndex];
            if (isset($tried[$symmetryKey])) {
                continue;
            }
            $tried[$symmetryKey] = true;

            $this->place($taskIndex, $employeeIndex);
            $this->currentCost += $cost;
            if ($this->groupsCanFinishWithin($this->costCap)) {
                $this->findLowerCostFrom($placedTaskCount + 1);
            }
            $this->currentCost -= $cost;
            $this->unplace($taskIndex, $employeeIndex);

            if ($this->stepLimitReached || $this->bestCost === $this->costLowerBound) {
                return;
            }
        }
    }

    private function resetSearch(int $maxSteps): void
    {
        $this->maxSteps = $maxSteps;
        $this->steps = 0;
        $this->stepLimitReached = false;
        $this->loads = array_fill(0, $this->employeeCount, 0);
        $this->current = array_fill(0, $this->taskCount, -1);
        $this->groupAssignedHours = array_fill(0, \count($this->employeeGroups), 0);
        $this->groupUnassignedHours = array_fill(0, \count($this->employeeGroups), 0);
        foreach ($this->groupsThatMustDoTask as $taskIndex => $sets) {
            foreach ($sets as $s) {
                $this->groupUnassignedHours[$s] += $this->durations[$taskIndex];
            }
        }
    }

    private function place(int $taskIndex, int $employeeIndex): void
    {
        $taskDuration = $this->durations[$taskIndex];
        $this->loads[$employeeIndex] += $taskDuration;
        $this->current[$taskIndex] = $employeeIndex;
        foreach ($this->groupsOfEmployee[$employeeIndex] as $s) {
            $this->groupAssignedHours[$s] += $taskDuration;
        }
        foreach ($this->groupsThatMustDoTask[$taskIndex] as $s) {
            $this->groupUnassignedHours[$s] -= $taskDuration;
        }
    }

    private function unplace(int $taskIndex, int $employeeIndex): void
    {
        $taskDuration = $this->durations[$taskIndex];
        $this->loads[$employeeIndex] -= $taskDuration;
        $this->current[$taskIndex] = -1;
        foreach ($this->groupsOfEmployee[$employeeIndex] as $s) {
            $this->groupAssignedHours[$s] -= $taskDuration;
        }
        foreach ($this->groupsThatMustDoTask[$taskIndex] as $s) {
            $this->groupUnassignedHours[$s] += $taskDuration;
        }
    }

    /**
     * Each group's employees must absorb the work that only they can do without exceeding the limit.
     */
    private function groupsCanFinishWithin(int $limit): bool
    {
        foreach ($this->employeeGroupSizes as $s => $size) {
            if ($this->groupAssignedHours[$s] + $this->groupUnassignedHours[$s] > $size * $limit) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, int> $assignment
     *
     * @return list<int>
     */
    private function loadsOf(array $assignment): array
    {
        $loads = array_fill(0, $this->employeeCount, 0);
        foreach ($assignment as $taskIndex => $employeeIndex) {
            $loads[$employeeIndex] += $this->durations[$taskIndex];
        }

        return $loads;
    }

    /**
     * @param array<int, int> $assignment
     */
    private function makespanOf(array $assignment): int
    {
        return max($this->loadsOf($assignment));
    }

    /**
     * @param array<int, int> $assignment
     */
    private function costOf(array $assignment): int
    {
        $cost = 0;
        foreach ($assignment as $taskIndex => $employeeIndex) {
            $cost += $this->rates[$employeeIndex] * $this->durations[$taskIndex];
        }

        return $cost;
    }

    /**
     * @param list<int> $loads
     *
     * @return array{int, int} the largest load and how many employees have it
     */
    private static function peak(array $loads): array
    {
        $max = max($loads);
        $count = 0;
        foreach ($loads as $load) {
            if ($load === $max) {
                ++$count;
            }
        }

        return [$max, $count];
    }

    private function roundUp(int $value): int
    {
        return intdiv($value + $this->granularity - 1, $this->granularity) * $this->granularity;
    }

    private static function gcd(int $a, int $b): int
    {
        while (0 !== $b) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }

    /**
     * @param list<int> $small
     * @param list<int> $large
     */
    private static function isSubset(array $small, array $large): bool
    {
        return [] === array_diff($small, $large);
    }
}
