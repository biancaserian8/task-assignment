<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\OptimizationInput;
use App\Model\OptimizationResult;

/**
 * Minimises makespan first and cost second. See docs/adr/0001.
 *
 * 1. Greedy: most constrained task first, longest first, to the least-loaded allowed employee.
 * 2. Local search: moves and swaps that improve (makespan, employees at makespan, cost).
 * 3. Lower bound check: stop if the makespan equals the lower bound.
 * 4. Depth-first branch-and-bound on makespan, then on cost under the best makespan.
 *
 * Both searches stop after a fixed number of steps, never after a time limit,
 * so identical inputs always give identical output.
 */
final class OptimizationService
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

    /** @var list<list<int>> the employee indices of each bound set, ascending */
    private array $boundSets;
    /** @var list<int> employees per bound set */
    private array $boundSetSizes;
    /** @var list<list<int>> bound set indices per task (the sets the task must stay inside) */
    private array $setsOfTask;
    /** @var list<list<int>> bound set indices per employee */
    private array $setsOfEmployee;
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
    private array $setLoad;
    /** @var list<int> */
    private array $setRemaining;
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

    public function optimize(OptimizationInput $input): OptimizationResult
    {
        if (0 === $input->taskCount()) {
            return new OptimizationResult([], 0, 0, 0, true);
        }

        $this->initialise($input);

        $this->lowerBound = $this->computeLowerBound();

        $assignment = $this->greedy();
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
        foreach ($this->durations as $d) {
            $this->granularity = self::gcd($this->granularity, $d);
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

        // Bound sets: every distinct list of allowed employees, plus every employee allowed for some task.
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
        $this->boundSets = array_values($sets);
        $this->boundSetSizes = array_map(\count(...), $this->boundSets);

        $this->setsOfTask = [];
        foreach ($this->allowed as $employeesOfTask) {
            $list = [];
            foreach ($this->boundSets as $s => $set) {
                if (self::isSubset($employeesOfTask, $set)) {
                    $list[] = $s;
                }
            }
            $this->setsOfTask[] = $list;
        }

        $this->setsOfEmployee = [];
        $this->signatures = [];
        $this->costSignatures = [];
        for ($e = 0; $e < $this->employeeCount; ++$e) {
            $list = [];
            foreach ($this->boundSets as $s => $set) {
                if (\in_array($e, $set, true)) {
                    $list[] = $s;
                }
            }
            $this->setsOfEmployee[] = $list;

            // One character per task: "1" when employee $e may take it.
            $signature = '';
            foreach ($this->isAllowed as $allowedForTask) {
                $signature .= isset($allowedForTask[$e]) ? '1' : '0';
            }
            $this->signatures[] = $signature;
            $this->costSignatures[] = $signature.'|'.$this->rates[$e];
        }
    }

    /**
     * The largest of:
     *  - the longest task;
     *  - for every set S of employees: the work that only S can do, divided over |S|;
     *  - for every set S: the two smallest of the |S|+1 longest tasks only S can do,
     *    because two of those tasks must share an employee.
     * Rounded up to the granularity, because every load is a multiple of it.
     */
    private function computeLowerBound(): int
    {
        $bound = max($this->durations);
        foreach ($this->boundSets as $s => $set) {
            $size = $this->boundSetSizes[$s];
            $inside = [];
            foreach ($this->setsOfTask as $i => $setsOfThisTask) {
                if (\in_array($s, $setsOfThisTask, true)) {
                    $inside[] = $this->durations[$i];
                }
            }
            $work = array_sum($inside);
            $bound = max($bound, $this->roundUp(intdiv($work + $size - 1, $size)));

            if (\count($inside) > $size) {
                rsort($inside);
                $bound = max($bound, $inside[$size - 1] + $inside[$size]);
            }
        }

        return $this->roundUp($bound);
    }

    /**
     * @return array<int, int>
     */
    private function greedy(): array
    {
        $loads = array_fill(0, $this->employeeCount, 0);
        $assignment = array_fill(0, $this->taskCount, -1);
        foreach ($this->order as $i) {
            $best = -1;
            foreach ($this->allowed[$i] as $e) {
                if (-1 === $best
                    || $loads[$e] < $loads[$best]
                    || ($loads[$e] === $loads[$best] && $this->rates[$e] < $this->rates[$best])) {
                    $best = $e;
                }
            }
            $assignment[$i] = $best;
            $loads[$best] += $this->durations[$i];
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
        $evaluate = static function (int $x, int $newX, int $y, int $newY, int $costDelta) use (&$loads, &$makespan, &$atMakespan): ?int {
            if ($newX > $makespan || $newY > $makespan) {
                return null;
            }
            $count = $atMakespan
                - (int) ($loads[$x] === $makespan) - (int) ($loads[$y] === $makespan)
                + (int) ($newX === $makespan) + (int) ($newY === $makespan);
            if ($count < $atMakespan || ($count === $atMakespan && $costDelta < 0)) {
                return $count;
            }

            return null;
        };
        $apply = static function (int $x, int $newX, int $y, int $newY, int $count) use (&$loads, &$makespan, &$atMakespan): void {
            $loads[$x] = $newX;
            $loads[$y] = $newY;
            if (0 === $count) {
                [$makespan, $atMakespan] = self::peak($loads);
            } else {
                $atMakespan = $count;
            }
        };

        for ($pass = 0; $pass < self::MAX_LOCAL_SEARCH_PASSES; ++$pass) {
            $improved = false;

            for ($i = 0; $i < $this->taskCount; ++$i) {
                $from = $assignment[$i];
                $d = $this->durations[$i];
                foreach ($this->allowed[$i] as $to) {
                    if ($to === $from) {
                        continue;
                    }
                    $count = $evaluate($from, $loads[$from] - $d, $to, $loads[$to] + $d, ($this->rates[$to] - $this->rates[$from]) * $d);
                    if (null !== $count) {
                        $apply($from, $loads[$from] - $d, $to, $loads[$to] + $d, $count);
                        $assignment[$i] = $to;
                        $from = $to;
                        $improved = true;
                    }
                }
            }

            for ($i = 0; $i < $this->taskCount; ++$i) {
                for ($j = $i + 1; $j < $this->taskCount; ++$j) {
                    $a = $assignment[$i];
                    $b = $assignment[$j];
                    if ($a === $b || !isset($this->isAllowed[$i][$b]) || !isset($this->isAllowed[$j][$a])) {
                        continue;
                    }
                    $di = $this->durations[$i];
                    $dj = $this->durations[$j];
                    $costDelta = ($this->rates[$b] - $this->rates[$a]) * $di + ($this->rates[$a] - $this->rates[$b]) * $dj;
                    $newA = $loads[$a] - $di + $dj;
                    $newB = $loads[$b] - $dj + $di;
                    $count = $evaluate($a, $newA, $b, $newB, $costDelta);
                    if (null !== $count) {
                        $apply($a, $newA, $b, $newB, $count);
                        $assignment[$i] = $b;
                        $assignment[$j] = $a;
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
        $this->dfsMakespan(0);

        return !$this->stepLimitReached || $this->bestMakespan === $this->lowerBound;
    }

    private function dfsMakespan(int $k): void
    {
        if (++$this->steps > $this->maxSteps) {
            $this->stepLimitReached = true;

            return;
        }
        if ($k === $this->taskCount) {
            // Loads placed before the best improved can exceed the new limit, so check again.
            $makespan = max($this->loads);
            if ($makespan < $this->bestMakespan) {
                $this->bestMakespan = $makespan;
                $this->bestAssignment = $this->current;
                $this->bestCost = $this->costOf($this->current);
            }

            return;
        }

        $i = $this->order[$k];
        $d = $this->durations[$i];

        // Least-loaded first, then lowest index. The key is load × employeeCount + index, so a plain
        // integer sort gives that order, and the remainder of the division gives the index back.
        $keys = [];
        foreach ($this->allowed[$i] as $e) {
            $keys[] = $this->loads[$e] * $this->employeeCount + $e;
        }
        sort($keys);

        $tried = [];
        foreach ($keys as $key) {
            $e = $key % $this->employeeCount;
            $limit = $this->bestMakespan - $this->granularity;
            if ($this->loads[$e] + $d > $limit) {
                break;
            }
            $symmetryKey = $this->signatures[$e].'@'.$this->loads[$e];
            if (isset($tried[$symmetryKey])) {
                continue;
            }
            $tried[$symmetryKey] = true;

            $this->place($i, $e);
            if ($this->setsFit($limit)) {
                $this->dfsMakespan($k + 1);
            }
            $this->unplace($i, $e);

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
            $i = $this->order[$k];
            $cheapest = PHP_INT_MAX;
            foreach ($this->allowed[$i] as $e) {
                $cheapest = min($cheapest, $this->rates[$e]);
            }
            $this->suffixMinCost[$k] = $this->suffixMinCost[$k + 1] + $cheapest * $this->durations[$i];
        }
        $this->costLowerBound = $this->suffixMinCost[0];
        if ($this->bestCost === $this->costLowerBound) {
            return;
        }

        $this->resetSearch(self::MAX_COST_SEARCH_STEPS);
        $this->costCap = $this->bestMakespan;
        $this->currentCost = 0;
        $this->dfsCost(0);
    }

    private function dfsCost(int $k): void
    {
        if (++$this->steps > $this->maxSteps) {
            $this->stepLimitReached = true;

            return;
        }
        if ($k === $this->taskCount) {
            $this->bestCost = $this->currentCost;
            $this->bestAssignment = $this->current;

            return;
        }

        $i = $this->order[$k];
        $d = $this->durations[$i];

        $tried = [];
        foreach ($this->allowedByRate[$i] as $e) {
            $cost = $this->rates[$e] * $d;
            if ($this->currentCost + $cost + $this->suffixMinCost[$k + 1] >= $this->bestCost) {
                break;
            }
            if ($this->loads[$e] + $d > $this->costCap) {
                continue;
            }
            $symmetryKey = $this->costSignatures[$e].'@'.$this->loads[$e];
            if (isset($tried[$symmetryKey])) {
                continue;
            }
            $tried[$symmetryKey] = true;

            $this->place($i, $e);
            $this->currentCost += $cost;
            if ($this->setsFit($this->costCap)) {
                $this->dfsCost($k + 1);
            }
            $this->currentCost -= $cost;
            $this->unplace($i, $e);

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
        $this->setLoad = array_fill(0, \count($this->boundSets), 0);
        $this->setRemaining = array_fill(0, \count($this->boundSets), 0);
        foreach ($this->setsOfTask as $i => $sets) {
            foreach ($sets as $s) {
                $this->setRemaining[$s] += $this->durations[$i];
            }
        }
    }

    private function place(int $i, int $e): void
    {
        $d = $this->durations[$i];
        $this->loads[$e] += $d;
        $this->current[$i] = $e;
        foreach ($this->setsOfEmployee[$e] as $s) {
            $this->setLoad[$s] += $d;
        }
        foreach ($this->setsOfTask[$i] as $s) {
            $this->setRemaining[$s] -= $d;
        }
    }

    private function unplace(int $i, int $e): void
    {
        $d = $this->durations[$i];
        $this->loads[$e] -= $d;
        $this->current[$i] = -1;
        foreach ($this->setsOfEmployee[$e] as $s) {
            $this->setLoad[$s] -= $d;
        }
        foreach ($this->setsOfTask[$i] as $s) {
            $this->setRemaining[$s] += $d;
        }
    }

    /**
     * Each set's employees must absorb the work that only they can do without exceeding the limit.
     */
    private function setsFit(int $limit): bool
    {
        foreach ($this->boundSetSizes as $s => $size) {
            if ($this->setLoad[$s] + $this->setRemaining[$s] > $size * $limit) {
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
        foreach ($assignment as $i => $e) {
            $loads[$e] += $this->durations[$i];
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
        foreach ($assignment as $i => $e) {
            $cost += $this->rates[$e] * $this->durations[$i];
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
