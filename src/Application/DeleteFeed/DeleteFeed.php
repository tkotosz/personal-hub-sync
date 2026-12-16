<?php

declare(strict_types=1);

namespace App\Application\DeleteFeed;

use App\Application\DeleteFeed\Component\DeleteIt;
use App\Application\Shared\ById;
use App\Application\Shared\FindSource;
use App\Domain\NotAFeed;
use App\Domain\Source;
use App\Domain\SourceNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a feed no longer followed, removed with every item kept from it. */
final readonly class DeleteFeed
{
    /** @return Pipeline<ById, Source, SourceNotFound|NotAFeed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Delete feed')
            ->pipe(FindSource::class)
            ->pipe(DeleteIt::class);
    }
}
