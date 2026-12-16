<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Dataset
{
    /**
     * @param list<Employee> $employees sorted by id
     * @param list<Task>     $tasks     sorted by id
     */
    public function __construct(
        public array $employees,
        public array $tasks,
    ) {
    }
}
