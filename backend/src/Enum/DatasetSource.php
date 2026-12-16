<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Where the dataset of a task assignment came from.
 */
enum DatasetSource: string
{
    case Sample = 'sample';
    case Request = 'request';
}
