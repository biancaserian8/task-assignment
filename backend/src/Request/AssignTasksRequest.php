<?php

declare(strict_types=1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Body of POST /api/assign-tasks, and the content of the CLI's --employees and --tasks files.
 *
 * The lists have no default value on purpose: a missing key leaves the property uninitialized,
 * while an explicit null is a type error. With both keys missing, isEmpty() is true and the
 * sample dataset is used.
 */
final class AssignTasksRequest
{
    public const array SERIALIZATION_CONTEXT = [
        'allow_extra_attributes' => false,
    ];

    /** @var list<EmployeeRequest> */
    #[Assert\Count(max: 30)]
    #[Assert\Valid]
    public array $employees;

    /** @var list<TaskRequest> */
    #[Assert\Count(max: 200)]
    #[Assert\Valid]
    public array $tasks;

    public function isEmpty(): bool
    {
        return !isset($this->employees) && !isset($this->tasks);
    }

    #[Assert\Callback]
    public function validateBothOrNeither(ExecutionContextInterface $context): void
    {
        if ($this->isEmpty()) {
            return;
        }
        foreach (['employees', 'tasks'] as $key) {
            if (!isset($this->{$key})) {
                $context->buildViolation('Send both "employees" and "tasks", or an empty body to use the sample dataset.')
                    ->atPath($key)
                    ->addViolation();
            }
        }
    }

    #[Assert\Callback]
    public function validateUniqueIds(ExecutionContextInterface $context): void
    {
        $seen = [];
        foreach ($this->employees ?? [] as $index => $employee) {
            if (!isset($employee->employeeId)) {
                continue;
            }
            if (isset($seen[$employee->employeeId])) {
                $context->buildViolation(\sprintf('Duplicate employeeId %d.', $employee->employeeId))
                    ->atPath(\sprintf('employees[%d].employeeId', $index))
                    ->addViolation();
            }
            $seen[$employee->employeeId] = true;
        }

        $seen = [];
        foreach ($this->tasks ?? [] as $index => $task) {
            if (!isset($task->taskId)) {
                continue;
            }
            if (isset($seen[$task->taskId])) {
                $context->buildViolation(\sprintf('Duplicate taskId %d.', $task->taskId))
                    ->atPath(\sprintf('tasks[%d].taskId', $index))
                    ->addViolation();
            }
            $seen[$task->taskId] = true;
        }
    }
}
