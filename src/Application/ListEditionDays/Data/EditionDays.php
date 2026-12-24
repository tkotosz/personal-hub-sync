<?php

declare(strict_types=1);

namespace App\Application\ListEditionDays\Data;

/** The days that have an edition. */
final readonly class EditionDays
{
    /** @param list<string> $days the latest first */
    public function __construct(public array $days)
    {
    }
}
