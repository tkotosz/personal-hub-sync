<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use DateTimeImmutable;

/** An edition as it is kept: its stories with the owner's choices. */
final readonly class KeptEdition
{
    /**
     * @param list<Story> $stories in the edition's order
     * @param array<value-of<Section>, int> $found
     */
    public function __construct(
        public string $day,
        public DateTimeImmutable $madeAt,
        public array $stories,
        public array $found,
    ) {
    }
}
