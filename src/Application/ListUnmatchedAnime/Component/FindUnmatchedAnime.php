<?php

declare(strict_types=1);

namespace App\Application\ListUnmatchedAnime\Component;

use App\Application\ListUnmatchedAnime\Data\UnmatchedAnime;
use App\Application\ListUnmatchedAnime\Data\UnmatchedAnimeQuery;
use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\AnimeStore;
use App\Domain\Sources;
use Psr\Clock\ClockInterface;

/**
 * An anime being watched is unmatched when it has been running for 10 days and none of its episodes was found in them.
 * Before the source `anime` has looked for 10 days itself, nothing can be said. The store can be down: that throws.
 */
final readonly class FindUnmatchedAnime
{
    private const string LATELY = '-10 days';

    public function __construct(
        private AnimeStore $store,
        private Sources $sources,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(UnmatchedAnimeQuery $query): UnmatchedAnime
    {
        $lately = $this->clock->now()->modify(self::LATELY);
        $source = $this->sources->find(AnimeStore::SOURCE_ID);
        if ($source === null || $source->createdAt > $lately) {
            return new UnmatchedAnime([], []);
        }
        $seen = [];
        $unknown = [];
        foreach ($this->store->names() as $name) {
            if ($name->animeId === null) {
                $unknown[] = $name->name;
            } elseif ($name->seenAt >= $lately) {
                $seen[$name->animeId] = true;
            }
        }
        $day = $lately->format('Y-m-d');
        $anime = array_values(array_filter(
            $this->store->all(),
            static fn (Anime $one): bool => $one->list === AnimeListStatus::Watching && !$one->finished
                && $one->startsOn !== null && $one->startsOn <= $day && !isset($seen[$one->id]),
        ));
        usort($anime, static fn (Anime $a, Anime $b): int => strcmp($a->shownTitle(), $b->shownTitle()));

        return new UnmatchedAnime($anime, $unknown);
    }
}
