<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Model\Dataset;
use App\Model\Employee;
use App\Model\Task;

/**
 * Builds datasets for tests. Random datasets use a fixed linear congruential generator,
 * so every run and every PHP version produces the same data.
 */
final class DatasetFactory
{
    /**
     * @param list<array{int, int, int|float}> $employees [id, skill, hourly rate]
     * @param list<array{int, int, int|float}> $tasks     [id, skill, hours]
     */
    public static function make(array $employees, array $tasks): Dataset
    {
        return new Dataset(
            array_map(static fn (array $e) => new Employee($e[0], $e[1], (int) round($e[2] * 100)), $employees),
            array_map(static fn (array $t) => new Task($t[0], $t[1], (int) round($t[2] * 100)), $tasks),
        );
    }

    /**
     * Every skill level from 1 to $maxSkill has at least one employee, so the dataset is feasible.
     *
     * @param array{int, int} $rateRange  whole currency units
     * @param array{int, int} $hoursRange whole hours
     */
    public static function random(
        int $seed,
        int $employeeCount,
        int $taskCount,
        int $maxSkill = 3,
        array $rateRange = [50, 500],
        array $hoursRange = [1, 8],
    ): Dataset {
        $state = $seed;
        $next = static function (int $min, int $max) use (&$state): int {
            $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;

            return $min + intdiv($state, 7) % ($max - $min + 1);
        };

        $employees = [];
        for ($id = 1; $id <= $employeeCount; ++$id) {
            $skill = $id <= $maxSkill ? $id : $next(1, $maxSkill);
            $employees[] = [$id, $skill, $next(...$rateRange)];
        }
        $tasks = [];
        for ($id = 1; $id <= $taskCount; ++$id) {
            $tasks[] = [$id, $next(1, $maxSkill), $next(...$hoursRange)];
        }

        return self::make($employees, $tasks);
    }
}
