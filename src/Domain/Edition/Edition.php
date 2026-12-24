<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use DateTimeImmutable;

/** An edition made: its headlines in order, and how many stories there were to choose from in each section. */
final readonly class Edition
{
    /**
     * @param list<Headline> $headlines
     * @param array<value-of<Section>, int> $found
     */
    public function __construct(
        public string $day,
        public DateTimeImmutable $madeAt,
        public array $headlines,
        public array $found,
    ) {
    }
}
