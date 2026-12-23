<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A season of MyAnimeList's calendar: `winter` is January to March, `fall` October to December. */
final readonly class AnimeSeason
{
    private const array NAMES = ['winter', 'spring', 'summer', 'fall'];

    /** @param int<0, 3> $quarter */
    private function __construct(public int $year, private int $quarter)
    {
    }

    public static function at(DateTimeImmutable $time): self
    {
        return new self((int) $time->format('Y'), min(3, max(0, intdiv((int) $time->format('n') - 1, 3))));
    }

    public function name(): string
    {
        return self::NAMES[$this->quarter];
    }

    public function next(): self
    {
        return $this->quarter === 3 ? new self($this->year + 1, 0) : new self($this->year, $this->quarter + 1);
    }

    public function previous(): self
    {
        return $this->quarter === 0 ? new self($this->year - 1, 3) : new self($this->year, $this->quarter - 1);
    }
}
