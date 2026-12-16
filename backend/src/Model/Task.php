<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Task
{
    /**
     * @param int $durationCentiHours duration in hundredths of an hour, so sums stay exact
     */
    public function __construct(
        public int $id,
        public int $skillLevel,
        public int $durationCentiHours,
    ) {
    }
}
