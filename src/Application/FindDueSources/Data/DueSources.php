<?php

declare(strict_types=1);

namespace App\Application\FindDueSources\Data;

use App\Domain\Source;

/** The sources due for a fetch, oldest first. */
final readonly class DueSources
{
    /** @param list<Source> $sources */
    public function __construct(public array $sources)
    {
    }
}
