<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\AssignmentStatus;
use App\Enum\AssignTasksExitCode;
use App\Exception\InvalidDatasetException;
use App\Resource\VariantSolutionResource;
use App\Resource\TaskAssignmentResource;
use App\Service\DatasetLoaderService;
use App\Service\TaskAssignmentService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:assign-tasks',
    description: 'Computes the minimum-cost and minimum-makespan task assignments for a dataset.',
)]
final readonly class AssignTasksCommand
{
    public function __construct(
        private DatasetLoaderService $datasetLoader,
        private TaskAssignmentService $taskAssignment,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Path to employees.json (use with --tasks; omit both for the sample dataset)')]
        ?string $employees = null,
        #[Option('Path to tasks.json (use with --employees; omit both for the sample dataset)')]
        ?string $tasks = null,
        #[Option('Print the same JSON document as POST /api/assign-tasks')]
        bool $json = false,
    ): int {
        try {
            [$dataset, $source] = $this->datasetLoader->fromFiles($employees, $tasks);
        } catch (InvalidDatasetException $e) {
            if ($json) {
                $io->writeln((string) json_encode(['errors' => $e->errors], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            } else {
                $io->error($e->errors);
            }

            return AssignTasksExitCode::InvalidInput->value;
        }

        $result = $this->taskAssignment->assign($dataset, $source);

        if ($json) {
            $io->writeln((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->render($io, $result);
        }

        return (AssignmentStatus::Feasible === $result->status() ? AssignTasksExitCode::Feasible : AssignTasksExitCode::Infeasible)->value;
    }

    private function render(SymfonyStyle $io, TaskAssignmentResource $result): void
    {
        $io->text(\sprintf('Source: %s dataset. Total hours: %s.', $result->source->value, $result->totalHours));

        if (null === $result->minCost || null === $result->minMakespan) {
            $io->error('Infeasible: no eligible employee for task(s) '.implode(', ', $result->unassignableTaskIds).'.');

            return;
        }

        $this->renderSolution($io, 'Minimum total cost', $result->minCost);
        $this->renderSolution($io, 'Minimum makespan', $result->minMakespan);
    }

    private function renderSolution(SymfonyStyle $io, string $title, VariantSolutionResource $solution): void
    {
        $io->section($title);

        $summary = \sprintf('Total cost: %s. Makespan: %s h.', $solution->totalCost, $solution->makespan);
        if (null !== $solution->lowerBound) {
            $summary .= \sprintf(' Lower bound: %s h. %s', $solution->lowerBound,
                $solution->optimal ? 'Proven optimal.' : 'Not proven optimal.');
        }
        $io->text($summary);

        $io->table(
            ['Employee', 'Hours', 'Cost', 'Tasks'],
            array_map(static fn (array $e) => [
                $e['employeeId'],
                $e['totalAssignedHours'],
                $e['cost'],
                implode(', ', $e['taskIds']),
            ], $solution->employees),
        );
    }
}
