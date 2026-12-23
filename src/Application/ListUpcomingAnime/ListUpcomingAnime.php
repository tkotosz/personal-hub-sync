<?php

declare(strict_types=1);

namespace App\Application\ListUpcomingAnime;

use App\Application\ListUpcomingAnime\Component\FindUpcomingAnime;
use App\Application\ListUpcomingAnime\Data\UpcomingAnime;
use App\Application\ListUpcomingAnime\Data\UpcomingAnimeQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the anime that start soon, all of them or those the owner planned. */
final readonly class ListUpcomingAnime
{
    /** @return Pipeline<UpcomingAnimeQuery, UpcomingAnime, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(UpcomingAnimeQuery::class, 'Upcoming anime')->pipe(FindUpcomingAnime::class);
    }
}
