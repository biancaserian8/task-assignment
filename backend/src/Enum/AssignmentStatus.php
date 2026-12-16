<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Whether every task of the dataset has an eligible employee.
 */
enum AssignmentStatus: string
{
    case Feasible = 'feasible';
    case Infeasible = 'infeasible';
}
