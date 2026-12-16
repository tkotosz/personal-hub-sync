<?php

declare(strict_types=1);

namespace App\Application\DeleteFeed\Component;

use App\Domain\Source;
use App\Domain\Sources;

/** The source removed, with its items. The store can be down: that throws. */
final readonly class DeleteIt
{
    public function __construct(private Sources $sources)
    {
    }

    public function __invoke(Source $source): Source
    {
        $this->sources->delete($source);

        return $source;
    }
}
