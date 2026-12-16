<?php

declare(strict_types=1);

namespace App\Application\ChangeSource;

use App\Application\ChangeSource\Component\ApplyChanges;
use App\Application\ChangeSource\Component\CheckChanges;
use App\Application\ChangeSource\Data\SourceChanges;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Domain\NotAFeed;
use App\Domain\Source;
use App\Domain\SourceNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a source switched on or off, or its settings changed. */
final readonly class ChangeSource
{
    /**
     * @return Pipeline<
     *     SourceChanges,
     *     Source,
     *     InvalidFetchInterval|InvalidKeepCount|InvalidFeedUrl|SourceNotFound|NotAFeed|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SourceChanges::class, 'Change source')
            ->pipe(CheckChanges::class)
            ->pipe(ApplyChanges::class);
    }
}
