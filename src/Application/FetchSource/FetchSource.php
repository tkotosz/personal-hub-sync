<?php

declare(strict_types=1);

namespace App\Application\FetchSource;

use App\Application\FetchSource\Component\KeepWhatCame;
use App\Application\FetchSource\Component\ReadSource;
use App\Application\FetchSource\Data\Fetched;
use App\Application\Shared\ById;
use App\Application\Shared\FindSource;
use App\Domain\SourceNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: a source fetched now (by the schedule or when asked), whether or not it is on:
 * its new items kept and announced, its status saved. A fetch that fails is a result with its
 * problem, not an error.
 */
final readonly class FetchSource
{
    /** @return Pipeline<ById, Fetched, SourceNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Fetch source')
            ->pipe(FindSource::class)
            ->pipe(ReadSource::class)
            ->pipe(KeepWhatCame::class);
    }
}
