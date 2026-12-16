<?php

declare(strict_types=1);

namespace App\Application\ShowSource\Component;

use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Application\Shared\ById;
use App\Domain\SourceNotFound;

/** The source asked for as a list shows it, or that there is none. The store can be down: that throws. */
final readonly class FindListedSource
{
    public function __construct(private ListedSources $sources)
    {
    }

    public function __invoke(ById $query): ListedSource|SourceNotFound
    {
        return $this->sources->source($query->id) ?? new SourceNotFound($query->id);
    }
}
