<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Model\OptimizationInput;
use App\Model\OptimizationResult;
use App\Service\MinCostService;
use App\Service\MinMakespanService;
use PHPUnit\Framework\TestCase;

final class MinCostServiceTest extends TestCase
{
    public function testGivesEachTaskToItsCheapestEligibleEmployee(): void
    {
        // Task 0 may go to employees 0 or 1, task 1 only to employee 0. Employee 1 is cheaper.
        $input = new OptimizationInput([100, 200], [[0, 1], [0]], [500, 300]);

        $result = $this->solve($input);

        self::assertSame([1, 0], $result->assignment);
        self::assertSame(300 * 100 + 500 * 200, $result->cost);
    }

    public function testKeepsTheCheapestEmployeeEvenWhenTheMakespanIsWorse(): void
    {
        // Two 1 h tasks. Employee 1 is cheaper, so both go to employee 1 (2 h),
        // although splitting them over both employees would finish in 1 h.
        $input = new OptimizationInput([100, 100], [[0, 1], [0, 1]], [500, 300]);

        $result = $this->solve($input);

        self::assertSame([1, 1], $result->assignment);
        self::assertSame(200, $result->makespan);
    }

    public function testSpreadsTasksAmongEmployeesWithTheSameLowestRate(): void
    {
        // Employees 1 and 2 share the lowest rate: the cost is the same either way,
        // so the tasks are split between them for the lowest makespan.
        $input = new OptimizationInput([100, 100], [[0, 1, 2], [0, 1, 2]], [500, 300, 300]);

        $result = $this->solve($input);

        self::assertSame(100, $result->makespan);
        self::assertSame(300 * 100 * 2, $result->cost);
        self::assertEqualsCanonicalizing([1, 2], $result->assignment);
    }

    private function solve(OptimizationInput $input): OptimizationResult
    {
        return new MinCostService(new MinMakespanService())->solve($input);
    }
}
