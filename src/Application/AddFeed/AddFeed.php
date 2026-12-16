<?php

declare(strict_types=1);

namespace App\Application\AddFeed;

use App\Application\AddFeed\Component\CheckFeed;
use App\Application\AddFeed\Component\SaveFeed;
use App\Application\AddFeed\Data\NewFeed;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Domain\InvalidSourceName;
use App\Domain\Source;
use App\Domain\SourceNameTaken;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a feed to follow added, its values checked, its name unique. */
final readonly class AddFeed
{
    /**
     * @return Pipeline<
     *     NewFeed,
     *     Source,
     *     InvalidSourceName|InvalidFeedUrl|InvalidFetchInterval|InvalidKeepCount|SourceNameTaken|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewFeed::class, 'Add feed')
            ->pipe(CheckFeed::class)
            ->pipe(SaveFeed::class);
    }
}
