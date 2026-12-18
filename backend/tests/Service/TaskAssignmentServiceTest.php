<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\DatasetSource;
use App\Model\Dataset;
use App\Service\DatasetLoaderService;
use App\Service\MinCostService;
use App\Service\MinMakespanService;
use App\Service\TaskAssignmentService;
use App\Tests\Factory\DatasetFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TaskAssignmentServiceTest extends KernelTestCase
{
    private TaskAssignmentService $service;

    protected function setUp(): void
    {
        $this->service = self::createService();
    }

    public function testInfeasibleWhenATaskHasNoEligibleEmployee(): void
    {
        $dataset = DatasetFactory::make(
            [[1, 1, 100], [2, 2, 200]],
            [[1, 1, 1], [2, 3, 2], [3, 2, 1], [4, 3, 1]],
        );

        $result = $this->assign($dataset);

        self::assertSame('infeasible', $result['status']);
        self::assertSame([2, 4], $result['unassignableTaskIds']);
        self::assertNull($result['minCost']);
        self::assertNull($result['minMakespan']);
        self::assertSame(5, $result['totalHours']);
    }

    public function testNoEmployeesWithTasksIsInfeasible(): void
    {
        $result = $this->assign(DatasetFactory::make([], [[1, 1, 1], [2, 1, 2]]));

        self::assertSame('infeasible', $result['status']);
        self::assertSame([1, 2], $result['unassignableTaskIds']);
    }

    public function testNoTasksIsFeasibleWithZeroCostAndMakespan(): void
    {
        $result = $this->assign(DatasetFactory::make([[1, 1, 100], [2, 2, 50]], []));

        self::assertSame('feasible', $result['status']);
        foreach (['minCost', 'minMakespan'] as $variant) {
            self::assertSame([], $result[$variant]['assignments']);
            self::assertSame(0, $result[$variant]['totalCost']);
            self::assertSame(0, $result[$variant]['makespan']);
            self::assertSame([
                ['employeeId' => 1, 'totalAssignedHours' => 0, 'cost' => 0, 'taskIds' => []],
                ['employeeId' => 2, 'totalAssignedHours' => 0, 'cost' => 0, 'taskIds' => []],
            ], $result[$variant]['employees']);
        }
    }

    public function testWidelyVaryingRatesSendCostVariantToTheCheapestEligibleEmployee(): void
    {
        $dataset = DatasetFactory::make(
            [[1, 3, 1_000_000], [2, 1, 0.01], [3, 2, 5], [4, 3, 250_000]],
            [[1, 1, 3], [2, 2, 2], [3, 3, 1], [4, 1, 4]],
        );

        $result = $this->assign($dataset);

        self::assertSame(
            [[1, 2], [2, 3], [3, 4], [4, 2]],
            self::pairs($result['minCost']['assignments']),
        );
        // 7 h × 0.01 + 2 h × 5 + 1 h × 250 000
        self::assertSame(250010.07, $result['minCost']['totalCost']);
        self::assertSame(7, $result['minCost']['makespan']);

        // The makespan variant spreads the work and pays for it.
        self::assertSame(4, $result['minMakespan']['makespan']);
        self::assertGreaterThan($result['minCost']['totalCost'], $result['minMakespan']['totalCost']);
        self::assertTrue($result['minMakespan']['optimal']);
    }

    public function testCostVariantBreaksTiesOnMakespan(): void
    {
        // Employees 1 and 2 have the same skill and rate: the cheapest cost allows any split.
        $dataset = DatasetFactory::make(
            [[1, 1, 100], [2, 1, 100], [3, 1, 900]],
            [[1, 1, 4], [2, 1, 3], [3, 1, 2], [4, 1, 1]],
        );

        $result = $this->assign($dataset);

        self::assertSame(1000, $result['minCost']['totalCost']);
        self::assertSame(5, $result['minCost']['makespan']);
        self::assertSame(0, $result['minCost']['employees'][2]['totalAssignedHours']);
    }

    public function testHighlySkewedDurations(): void
    {
        // One 100 h task and many 0.25 h tasks: the long task alone sets the makespan.
        $tasks = [[1, 1, 100]];
        for ($id = 2; $id <= 41; ++$id) {
            $tasks[] = [$id, 1, 0.25];
        }
        $dataset = DatasetFactory::make([[1, 1, 10], [2, 1, 20], [3, 1, 30]], $tasks);

        $result = $this->assign($dataset);

        self::assertSame(110, $result['totalHours']);
        self::assertSame(100, $result['minMakespan']['makespan']);
        self::assertSame(100, $result['minMakespan']['lowerBound']);
        self::assertTrue($result['minMakespan']['optimal']);
        // The cheapest employee takes the long task and is then full; the next cheapest takes the short ones.
        self::assertSame(100 * 10 + 10 * 20, $result['minMakespan']['totalCost']);
        self::assertSame(1100, $result['minCost']['totalCost']);
        self::assertSame(110, $result['minCost']['makespan']);
    }

    public function testSkewedDurationsRestrictedToFewEmployees(): void
    {
        $dataset = DatasetFactory::make(
            [[1, 2, 100], [2, 2, 100], [3, 1, 10], [4, 1, 10]],
            [[1, 2, 50], [2, 2, 0.5], [3, 2, 0.5], [4, 2, 49], [5, 1, 1], [6, 1, 9]],
        );

        $result = $this->assign($dataset);

        // Only employees 1 and 2 can do the 100 h of skill-2 work: 50 + (49 + 0.5 + 0.5).
        self::assertSame(50, $result['minMakespan']['lowerBound']);
        self::assertSame(50, $result['minMakespan']['makespan']);
        self::assertTrue($result['minMakespan']['optimal']);
    }

    public function testDecimalValuesAreRoundedToCents(): void
    {
        $dataset = DatasetFactory::make([[1, 1, 10.25]], [[1, 1, 1.5], [2, 1, 0.33]]);

        $result = $this->assign($dataset);

        // 10.25 × 1.83 = 18.7575
        self::assertSame(18.76, $result['minCost']['totalCost']);
        self::assertSame(1.83, $result['minCost']['makespan']);
        self::assertSame(1.83, $result['totalHours']);
    }

    public function testSampleDataset(): void
    {
        $result = $this->assignSample();

        self::assertSame('sample', $result['source']);
        self::assertSame(78, $result['totalHours']);

        // Employee 8 (80/h) is the cheapest for every skill-1 task (27 h);
        // employee 4 (300/h) is the cheapest for every skill-2 and skill-3 task (51 h).
        self::assertSame(17460, $result['minCost']['totalCost']);
        self::assertSame(51, $result['minCost']['makespan']);
        self::assertCount(10, $result['minCost']['employees']);

        // 51 h of skill-2+ work over 5 eligible employees needs at least 10.2 h, so 11 h in whole hours.
        self::assertSame(11, $result['minMakespan']['makespan']);
        self::assertSame(11, $result['minMakespan']['lowerBound']);
        self::assertTrue($result['minMakespan']['optimal']);
        self::assertSame(24930, $result['minMakespan']['totalCost']);
    }

    public function testEverySolutionIsConsistent(): void
    {
        foreach ([1, 2, 3] as $seed) {
            $dataset = DatasetFactory::random($seed, 12, 80);
            $result = $this->assign($dataset);
            self::assertConsistent($dataset, $result['minCost']);
            self::assertConsistent($dataset, $result['minMakespan']);
            self::assertLessThanOrEqual($result['minMakespan']['totalCost'], $result['minCost']['totalCost']);
            self::assertLessThanOrEqual($result['minCost']['makespan'], $result['minMakespan']['makespan']);
        }
    }

    public function testIdenticalInputGivesIdenticalOutput(): void
    {
        $dataset = DatasetFactory::random(7, 30, 200);

        $first = json_encode($this->service->assign($dataset, DatasetSource::Request));
        $second = json_encode(self::createService()->assign(DatasetFactory::random(7, 30, 200), DatasetSource::Request));

        self::assertSame($first, $second);
    }

    /**
     * @param array{int, int} $hoursRange whole hours
     */
    #[DataProvider('performanceDatasets')]
    public function testPerformance(int $seed, int $employees, int $tasks, array $hoursRange): void
    {
        $dataset = DatasetFactory::random($seed, $employees, $tasks, 3, [1, 1000], $hoursRange);

        $start = hrtime(true);
        $result = $this->assign($dataset);
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame('feasible', $result['status']);
        self::assertCount($tasks, $result['minMakespan']['assignments']);
        self::assertLessThan(1.0, $seconds, \sprintf('%d tasks × %d employees took %.3f s', $tasks, $employees, $seconds));
    }

    /**
     * @return iterable<string, array{int, int, int, array{int, int}}>
     */
    public static function performanceDatasets(): iterable
    {
        foreach ([[50, 5], [50, 30], [100, 15], [150, 20], [200, 5], [200, 30]] as [$tasks, $employees]) {
            foreach ([[1, 8], [1, 1000]] as $hours) {
                foreach ([1, 2, 3] as $seed) {
                    yield \sprintf('%d tasks × %d employees, %d-%d h, seed %d', $tasks, $employees, $hours[0], $hours[1], $seed) => [$seed, $employees, $tasks, $hours];
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function assignSample(): array
    {
        self::bootKernel();
        [$dataset, $source] = self::getContainer()->get(DatasetLoaderService::class)->fromRequest(null);

        return self::decode($this->service->assign($dataset, $source));
    }

    /**
     * The response as the client sees it.
     *
     * @return array<string, mixed>
     */
    private function assign(Dataset $dataset): array
    {
        return self::decode($this->service->assign($dataset, DatasetSource::Request));
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(\JsonSerializable $resource): array
    {
        return json_decode((string) json_encode($resource), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array{taskId: int, employeeId: int}> $assignments
     *
     * @return list<array{int, int}>
     */
    private static function pairs(array $assignments): array
    {
        return array_map(static fn (array $a) => [$a['taskId'], $a['employeeId']], $assignments);
    }

    /**
     * @param array<string, mixed> $solution
     */
    private static function assertConsistent(Dataset $dataset, array $solution): void
    {
        $employees = [];
        foreach ($dataset->employees as $employee) {
            $employees[$employee->id] = $employee;
        }
        $hours = array_fill_keys(array_keys($employees), 0);
        $cost = 0;
        foreach ($dataset->tasks as $i => $task) {
            $pair = $solution['assignments'][$i];
            self::assertSame($task->id, $pair['taskId']);
            $employee = $employees[$pair['employeeId']];
            self::assertTrue($employee->isEligibleFor($task), "task {$task->id} on employee {$employee->id}");
            $hours[$employee->id] += $task->durationCentiHours;
            $cost += $employee->hourlyRateCents * $task->durationCentiHours;
        }

        self::assertEqualsWithDelta(max($hours) / 100, $solution['makespan'], 1e-9);
        self::assertEqualsWithDelta(round($cost / 10_000, 2), $solution['totalCost'], 1e-9);
        self::assertSame(array_keys($employees), array_column($solution['employees'], 'employeeId'));
        foreach ($solution['employees'] as $summary) {
            self::assertEqualsWithDelta($hours[$summary['employeeId']] / 100, $summary['totalAssignedHours'], 1e-9);
        }
    }

    private static function createService(): TaskAssignmentService
    {
        $minMakespan = new MinMakespanService();

        return new TaskAssignmentService(new MinCostService($minMakespan), $minMakespan);
    }
}
