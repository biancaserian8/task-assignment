<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Model\OptimizationInput;
use App\Service\OptimizationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OptimizationServiceTest extends TestCase
{
    public function testNoTasksGivesEmptyResult(): void
    {
        $result = new OptimizationService()->optimize(new OptimizationInput([], [], [100]));

        self::assertSame([], $result->assignment);
        self::assertSame(0, $result->makespan);
        self::assertTrue($result->optimal);
    }

    public function testLowerBoundUsesWorkOnlyARestrictedGroupCanDo(): void
    {
        // Employee 0 alone may take tasks 0 and 1 (4 h together); everyone may take task 2.
        $input = new OptimizationInput([200, 200, 100], [[0], [0], [0, 1, 2]], [100, 100, 100]);

        $result = new OptimizationService()->optimize($input);

        self::assertSame(400, $result->lowerBound);
        self::assertSame(400, $result->makespan);
        self::assertTrue($result->optimal);
    }

    public function testLowerBoundUsesPigeonholeOnLongestTasks(): void
    {
        // Three 5 h tasks on two employees: two of them must share an employee.
        $input = new OptimizationInput([500, 500, 500], [[0, 1], [0, 1], [0, 1]], [100, 100]);

        self::assertSame(1000, new OptimizationService()->optimize($input)->lowerBound);
    }

    public function testPrefersCheaperAssignmentWhenMakespanIsEqual(): void
    {
        // Two 1 h tasks, three employees. A makespan of 1 h needs two different employees;
        // the cheapest such pair is the employees at 400 and 100.
        $input = new OptimizationInput([100, 100], [[0, 1, 2], [0, 1, 2]], [500, 400, 100]);

        $result = new OptimizationService()->optimize($input);

        self::assertSame(100, $result->makespan);
        self::assertSame((400 + 100) * 100, $result->cost);
    }

    /**
     * Compares the optimization with an exhaustive search over every assignment.
     */
    #[DataProvider('smallInputs')]
    public function testMatchesExhaustiveSearch(OptimizationInput $input): void
    {
        [$bestMakespan, $bestCost] = self::exhaustive($input);

        $result = new OptimizationService()->optimize($input);

        self::assertSame($bestMakespan, $result->makespan, 'makespan');
        self::assertSame($bestCost, $result->cost, 'cost at that makespan');
        self::assertTrue($result->optimal);
        self::assertLessThanOrEqual($result->makespan, $result->lowerBound);
        self::assertValid($input, $result->assignment);
    }

    /**
     * @return iterable<string, array{OptimizationInput}>
     */
    public static function smallInputs(): iterable
    {
        $state = 42;
        $next = static function (int $min, int $max) use (&$state): int {
            $state = ($state * 1103515245 + 12345) % 2_147_483_648;

            return $min + intdiv($state, 7) % ($max - $min + 1);
        };

        for ($case = 0; $case < 300; ++$case) {
            $employees = $next(1, 4);
            $tasks = $next(1, 7);
            $rates = [];
            for ($e = 0; $e < $employees; ++$e) {
                $rates[] = $next(1, 6) * 100;
            }
            $durations = [];
            $allowedEmployees = [];
            for ($t = 0; $t < $tasks; ++$t) {
                $durations[] = $next(1, 9) * 50;
                // A random non-empty group of employees: each one is allowed with a 50% chance.
                do {
                    $employeesOfTask = array_values(array_filter(
                        range(0, $employees - 1),
                        static fn () => 1 === $next(0, 1),
                    ));
                } while ([] === $employeesOfTask);
                $allowedEmployees[] = $employeesOfTask;
            }

            yield "case $case" => [new OptimizationInput($durations, $allowedEmployees, $rates)];
        }
    }

    /**
     * @return array{int, int} minimum makespan, and minimum cost among assignments with that makespan
     */
    private static function exhaustive(OptimizationInput $input): array
    {
        $n = $input->taskCount();
        $m = $input->employeeCount();
        $best = [PHP_INT_MAX, PHP_INT_MAX];
        $assignment = array_fill(0, $n, 0);
        $total = $m ** $n;
        for ($code = 0; $code < $total; ++$code) {
            $rest = $code;
            $valid = true;
            for ($i = 0; $i < $n; ++$i) {
                $assignment[$i] = $rest % $m;
                $rest = intdiv($rest, $m);
                if (!\in_array($assignment[$i], $input->allowedEmployees[$i], true)) {
                    $valid = false;
                    break;
                }
            }
            if (!$valid) {
                continue;
            }
            $loads = array_fill(0, $m, 0);
            $cost = 0;
            foreach ($assignment as $i => $e) {
                $loads[$e] += $input->durations[$i];
                $cost += $input->hourlyRates[$e] * $input->durations[$i];
            }
            $candidate = [max($loads), $cost];
            if ($candidate < $best) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * @param list<int> $assignment
     */
    private static function assertValid(OptimizationInput $input, array $assignment): void
    {
        self::assertCount($input->taskCount(), $assignment);
        foreach ($assignment as $i => $e) {
            self::assertContains($e, $input->allowedEmployees[$i], "task $i on employee $e");
        }
    }
}
