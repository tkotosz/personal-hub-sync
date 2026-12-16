<?php

declare(strict_types=1);

namespace App\Application\AskFetch;

use App\Application\AskFetch\Component\MarkAsked;
use App\Application\Shared\ById;
use App\Application\Shared\FindSource;
use App\Domain\Source;
use App\Domain\SourceNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: a fetch asked for, made by the schedule within a minute, whether the source is on
 * or not. For an export source, whose fetch takes minutes (IMDb prepares its exports), in place of
 * a fetch while the owner waits.
 */
final readonly class AskFetch
{
    /** @return Pipeline<ById, Source, SourceNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Ask fetch')
            ->pipe(FindSource::class)
            ->pipe(MarkAsked::class);
    }
}
