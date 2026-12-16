<?php

declare(strict_types=1);

namespace App\Application\FindDueSources\Component;

use App\Application\FindDueSources\Data\DueQuery;
use App\Application\FindDueSources\Data\DueSources;
use App\Domain\Source;
use App\Domain\Sources;
use Psr\Clock\ClockInterface;

/** The sources that are on and whose interval has passed since their last fetch. The store can be down: that throws. */
final readonly class FindDue
{
    public function __construct(private Sources $sources, private ClockInterface $clock)
    {
    }

    public function __invoke(DueQuery $query): DueSources
    {
        $now = $this->clock->now();

        return new DueSources(array_values(array_filter(
            $this->sources->all(),
            static fn (Source $source): bool => $source->isDueAt($now),
        )));
    }
}
