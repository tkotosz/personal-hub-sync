<?php

declare(strict_types=1);

namespace App\Application\ListUnmatchedAnime;

use App\Application\ListUnmatchedAnime\Component\FindUnmatchedAnime;
use App\Application\ListUnmatchedAnime\Data\UnmatchedAnime;
use App\Application\ListUnmatchedAnime\Data\UnmatchedAnimeQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the anime the owner watches whose episodes the hub can't find, and the names to choose from. */
final readonly class ListUnmatchedAnime
{
    /** @return Pipeline<UnmatchedAnimeQuery, UnmatchedAnime, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(UnmatchedAnimeQuery::class, 'Unmatched anime')->pipe(FindUnmatchedAnime::class);
    }
}
