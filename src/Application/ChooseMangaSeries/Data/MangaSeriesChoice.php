<?php

declare(strict_types=1);

namespace App\Application\ChooseMangaSeries\Data;

/** The owner says that this manga is this series on MangaUpdates. */
final readonly class MangaSeriesChoice
{
    public function __construct(public int $mangaId, public int $seriesId)
    {
    }
}
