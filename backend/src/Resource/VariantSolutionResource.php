<?php

declare(strict_types=1);

namespace App\Resource;

/**
 * One variant's solution: the assignment, its total cost and makespan, and every employee's load.
 * Hours and money are in currency units and hours, rounded to 2 decimals.
 */
final readonly class VariantSolutionResource implements \JsonSerializable
{
    /**
     * @param list<array{taskId: int, employeeId: int}>                                                        $assignments sorted by taskId
     * @param list<array{employeeId: int, totalAssignedHours: int|float, cost: int|float, taskIds: list<int>}> $employees   every employee, sorted by employeeId
     * @param int|float|null                                                                                   $lowerBound  makespan variant only
     * @param bool|null                                                                                        $optimal     makespan variant only
     */
    public function __construct(
        public array $assignments,
        public int|float $totalCost,
        public int|float $makespan,
        public array $employees,
        public int|float|null $lowerBound = null,
        public ?bool $optimal = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $data = [
            'assignments' => $this->assignments,
            'totalCost' => $this->totalCost,
            'makespan' => $this->makespan,
            'employees' => $this->employees,
        ];
        if (null !== $this->lowerBound) {
            $data['lowerBound'] = $this->lowerBound;
            $data['optimal'] = $this->optimal;
        }

        return $data;
    }
}
