<?php

declare(strict_types=1);

namespace App\Application\ShowTeletalDish\Data;

/** A dish on a week's menu (`2027-W01`): its day (1: Monday) and its code. */
final readonly class DishQuery
{
    public function __construct(public string $week, public int $day, public string $code)
    {
    }
}
