<?php

declare(strict_types=1);

namespace App\Application\ShowSource;

use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\Shared\ById;
use App\Application\ShowSource\Component\FindListedSource;
use App\Domain\SourceNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: one source with its status and how many items are kept from it. */
final readonly class ShowSource
{
    /** @return Pipeline<ById, ListedSource, SourceNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Show source')
            ->pipe(FindListedSource::class);
    }
}
