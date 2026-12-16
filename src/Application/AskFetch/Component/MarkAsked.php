<?php

declare(strict_types=1);

namespace App\Application\AskFetch\Component;

use App\Domain\Source;
use App\Domain\Sources;

/** The source marked for a fetch at the schedule's next look. The store can be down: that throws. */
final readonly class MarkAsked
{
    public function __construct(private Sources $sources)
    {
    }

    public function __invoke(Source $source): Source
    {
        $asked = $source->askedToFetch();
        $this->sources->save($asked);

        return $asked;
    }
}
