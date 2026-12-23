<?php

declare(strict_types=1);

namespace App\Application\ChooseMangaSeries;

use App\Application\ChooseMangaSeries\Component\KeepSeries;
use App\Application\ChooseMangaSeries\Data\MangaSeriesChoice;
use App\Application\ChooseMangaSeries\Error\MangaNotFound;
use App\Application\ChooseMangaSeries\Error\SeriesNotOffered;
use App\Domain\Manga;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner picks the series on MangaUpdates of a manga the hub could not find by itself. */
final readonly class ChooseMangaSeries
{
    /** @return Pipeline<MangaSeriesChoice, Manga, MangaNotFound|SeriesNotOffered|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MangaSeriesChoice::class, 'Choose manga series')->pipe(KeepSeries::class);
    }
}
