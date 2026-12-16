<?php

declare(strict_types=1);

namespace App\Tests\Request;

use App\Exception\InvalidDatasetException;
use App\Service\DatasetLoaderService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Validation rules of AssignTasksRequest, through the same mapping and validation the CLI uses.
 * The HTTP endpoint applies the same rules through #[MapRequestPayload].
 */
final class AssignTasksRequestTest extends KernelTestCase
{
    private DatasetLoaderService $loader;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->loader = self::getContainer()->get(DatasetLoaderService::class);
    }

    public function testMapsAndSortsById(): void
    {
        $dataset = $this->loader->fromPayload(
            [
                ['employeeId' => 2, 'skillLevel' => 1, 'hourlyRate' => 12.5],
                ['employeeId' => 1, 'skillLevel' => 3, 'hourlyRate' => 100],
            ],
            [['taskId' => 1, 'skillLevel' => 2, 'estimation' => 0.75]],
        );

        self::assertSame([1, 2], array_map(static fn ($e) => $e->id, $dataset->employees));
        self::assertSame(1250, $dataset->employees[1]->hourlyRateCents);
        self::assertSame(75, $dataset->tasks[0]->durationCentiHours);
    }

    public function testAcceptsEmptyLists(): void
    {
        $dataset = $this->loader->fromPayload([], []);

        self::assertSame([], $dataset->employees);
        self::assertSame([], $dataset->tasks);
    }

    public function testAcceptsTheMaximumSize(): void
    {
        $dataset = $this->loader->fromPayload(
            array_map(static fn (int $id) => ['employeeId' => $id, 'skillLevel' => 1, 'hourlyRate' => 10], range(1, 30)),
            array_map(static fn (int $id) => ['taskId' => $id, 'skillLevel' => 1, 'estimation' => 1], range(1, 200)),
        );

        self::assertCount(30, $dataset->employees);
        self::assertCount(200, $dataset->tasks);
    }

    /**
     * @param list<string> $expectedErrors
     */
    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInput(mixed $employees, mixed $tasks, array $expectedErrors): void
    {
        try {
            $this->loader->fromPayload($employees, $tasks);
        } catch (InvalidDatasetException $e) {
            self::assertSame($expectedErrors, $e->errors);

            return;
        }
        self::fail('Expected InvalidDatasetException.');
    }

    /**
     * @return iterable<string, array{mixed, mixed, list<string>}>
     */
    public static function invalidInputs(): iterable
    {
        $employee = ['employeeId' => 1, 'skillLevel' => 1, 'hourlyRate' => 10];
        $task = ['taskId' => 1, 'skillLevel' => 1, 'estimation' => 1];

        yield 'null lists' => [null, null, [
            'employees: This value should be of type array of employees.',
            'tasks: This value should be of type array of tasks.',
        ]];
        yield 'item not an object' => [[1], [$task], ['employees[0]: This value should be an object.']];
        yield 'unknown field' => [[$employee + ['x' => 1]], [$task], ['Unknown key "employees[0].x".']];
        yield 'missing field' => [[['employeeId' => 1, 'skillLevel' => 1]], [$task], ['employees[0].hourlyRate: This value should not be null.']];
        yield 'zero skill' => [[$employee], [['skillLevel' => 0] + $task], ['tasks[0].skillLevel: This value should be positive.']];
        yield 'decimal skill' => [[['skillLevel' => 1.5] + $employee], [$task], ['employees[0].skillLevel: This value should be of type int.']];
        yield 'negative rate' => [[['hourlyRate' => -1] + $employee], [$task], ['employees[0].hourlyRate: This value should be positive.']];
        yield 'zero estimation' => [[$employee], [['estimation' => 0] + $task], ['tasks[0].estimation: This value should be positive.']];
        yield 'string number' => [[$employee], [['estimation' => '2'] + $task], ['tasks[0].estimation: This value should be of type float|int.']];
        yield 'three decimals' => [[$employee], [['estimation' => 1.125] + $task], ['tasks[0].estimation: This value should be a multiple of 0.01.']];
        yield 'rate too large' => [[['hourlyRate' => 1_000_001] + $employee], [$task], ['employees[0].hourlyRate: This value should be less than or equal to 1000000.']];
        yield 'duplicate id' => [[$employee, $employee], [$task], ['employees[1].employeeId: Duplicate employeeId 1.']];
        yield 'too many employees' => [
            array_map(static fn (int $id) => ['employeeId' => $id, 'skillLevel' => 1, 'hourlyRate' => 10], range(1, 31)),
            [$task],
            ['employees: This collection should contain 30 elements or less.'],
        ];
        yield 'too many tasks' => [
            [$employee],
            array_map(static fn (int $id) => ['taskId' => $id, 'skillLevel' => 1, 'estimation' => 1], range(1, 201)),
            ['tasks: This collection should contain 200 elements or less.'],
        ];
    }
}
