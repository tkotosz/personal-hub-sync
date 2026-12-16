<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Source;
use App\Domain\SourceNotFound;
use App\Domain\Sources;

/** The source asked for, or that there is none. The store can be down: that throws. */
final readonly class FindSource
{
    public function __construct(private Sources $sources)
    {
    }

    public function __invoke(ById $command): Source|SourceNotFound
    {
        return $this->sources->find($command->id) ?? new SourceNotFound($command->id);
    }
}
