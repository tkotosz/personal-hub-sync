<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/** A moment as it is in Budapest, where the cinemas of the calendar are. */
final readonly class BudapestTime
{
    /** no message about a cinema at night */
    private const int DAY_STARTS_AT = 8;

    private DateTimeImmutable $here;

    public function __construct(DateTimeImmutable $at)
    {
        $this->here = $at->setTimezone(new DateTimeZone('Europe/Budapest'));
    }

    /** YYYY-MM-DD */
    public function today(): string
    {
        return $this->here->format('Y-m-d');
    }

    /** Whether it is 8:00 or later, up to midnight. */
    public function isDaytime(): bool
    {
        return (int) $this->here->format('G') >= self::DAY_STARTS_AT;
    }

    /** The day this many days from today. */
    public function in(int $days): string
    {
        return $this->here->modify("+$days days")->format('Y-m-d');
    }
}
