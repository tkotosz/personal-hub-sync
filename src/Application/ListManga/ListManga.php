<?php

declare(strict_types=1);

namespace App\Application\ListManga;

use App\Application\ListManga\Component\FindManga;
use App\Application\ListManga\Data\MangaBeingRead;
use App\Application\ListManga\Data\MangaQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the manga the owner is reading, which series each is on MangaUpdates, and its latest chapter. */
final readonly class ListManga
{
    /** @return Pipeline<MangaQuery, MangaBeingRead, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MangaQuery::class, 'Manga being read')->pipe(FindManga::class);
    }
}
