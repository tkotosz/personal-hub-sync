<?php

declare(strict_types=1);

namespace App\Application\ChooseMangaSeries\Component;

use App\Application\ChooseMangaSeries\Data\MangaSeriesChoice;
use App\Application\ChooseMangaSeries\Error\MangaNotFound;
use App\Application\ChooseMangaSeries\Error\SeriesNotOffered;
use App\Domain\Manga;
use App\Domain\MangaSeries;
use App\Domain\MangaStore;

/** The choice kept. The next fetch of the source `manga` reads its chapters. The store can be down: that throws. */
final readonly class KeepSeries
{
    public function __construct(private MangaStore $store)
    {
    }

    public function __invoke(MangaSeriesChoice $choice): Manga|MangaNotFound|SeriesNotOffered
    {
        $manga = array_find($this->store->all(), static fn (Manga $one): bool => $one->id === $choice->mangaId);
        if ($manga === null) {
            return new MangaNotFound($choice->mangaId);
        }
        $series = array_find(
            $manga->candidates,
            static fn (MangaSeries $one): bool => $one->id === $choice->seriesId,
        );
        if ($series === null) {
            return new SeriesNotOffered($choice->seriesId);
        }
        $manga = $manga->chosenAs($series);
        $this->store->keep([$manga]);

        return $manga;
    }
}
