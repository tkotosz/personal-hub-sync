<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use DateTimeImmutable;
use DateTimeZone;

/** The day of an edition: it has what came between 8:00 in Budapest the day before and 8:00 on the day itself. */
final readonly class EditionDay
{
    private function __construct(private DateTimeImmutable $eight)
    {
    }

    /** The day of the edition that is out at this moment: before 8:00 it is still yesterday's. */
    public static function at(DateTimeImmutable $now): self
    {
        $here = $now->setTimezone(new DateTimeZone('Europe/Budapest'));
        $eight = $here->setTime(8, 0);

        return new self($here < $eight ? $eight->modify('-1 day') : $eight);
    }

    /** YYYY-MM-DD */
    public function asString(): string
    {
        return $this->eight->format('Y-m-d');
    }

    public function from(): DateTimeImmutable
    {
        return $this->eight->modify('-1 day');
    }

    /** The moment it ends, not its own any more. */
    public function until(): DateTimeImmutable
    {
        return $this->eight;
    }
}
