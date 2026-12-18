<?php

declare(strict_types=1);

namespace App\Resource;

use App\Enum\AssignmentStatus;
use App\Enum\DatasetSource;

/**
 * Response of POST /api/assign-tasks and of `app:assign-tasks --json`.
 */
final readonly class TaskAssignmentResource implements \JsonSerializable
{
    /**
     * @param list<int> $unassignableTaskIds tasks with no eligible employee
     */
    public function __construct(
        public DatasetSource $source,
        public array $unassignableTaskIds,
        public int|float $totalHours,
        public ?VariantSolutionResource $minCost,
        public ?VariantSolutionResource $minMakespan,
    ) {
    }

    public function status(): AssignmentStatus
    {
        return [] === $this->unassignableTaskIds ? AssignmentStatus::Feasible : AssignmentStatus::Infeasible;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'source' => $this->source->value,
            'status' => $this->status()->value,
            'unassignableTaskIds' => $this->unassignableTaskIds,
            'totalHours' => $this->totalHours,
            'minCost' => $this->minCost,
            'minMakespan' => $this->minMakespan,
        ];
    }
}
