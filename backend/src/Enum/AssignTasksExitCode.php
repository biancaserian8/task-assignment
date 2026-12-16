<?php

declare(strict_types=1);

namespace App\Enum;

enum AssignTasksExitCode: int
{
    case Feasible = 0;
    case Infeasible = 1;
    case InvalidInput = 2;
}
