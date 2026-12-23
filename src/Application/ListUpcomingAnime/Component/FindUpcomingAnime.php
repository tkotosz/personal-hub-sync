<?php

declare(strict_types=1);

namespace App\Application\ListUpcomingAnime\Component;

use App\Application\ListUpcomingAnime\Data\UpcomingAnime;
use App\Application\ListUpcomingAnime\Data\UpcomingAnimeQuery;
use App\Domain\Anime;
use App\Domain\AnimeStore;

/** Music videos and advertisements are left out, unless the owner planned them. The store can be down: that throws. */
final readonly class FindUpcomingAnime
{
    public function __construct(private AnimeStore $store)
    {
    }

    public function __invoke(UpcomingAnimeQuery $query): UpcomingAnime
    {
        $anime = array_values(array_filter(
            $this->store->all(),
            static fn (Anime $one): bool => $one->startsBetween($query->from, $query->through)
                && ($query->list === null ? $one->list !== null || !$one->isClip() : $one->list === $query->list),
        ));
        usort($anime, static fn (Anime $a, Anime $b): int
            => [$a->startKey(), $a->shownTitle(), $a->id] <=> [$b->startKey(), $b->shownTitle(), $b->id]);

        return new UpcomingAnime($anime);
    }
}
