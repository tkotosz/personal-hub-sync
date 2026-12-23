<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\AnimeListStatus;
use App\Domain\AnimeSeason;
use App\Domain\AnimeStore;
use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\MangaStore;
use App\Domain\MyAnimeList;
use App\Domain\MyAnimeListList;
use App\Domain\Source;
use Psr\Clock\ClockInterface;

/**
 * A MyAnimeList source read: both lists, each from the newest change the last fetch saw (all of
 * them the first time). An entry changed again is a new item (its version is in its id); one seen
 * before is not. What is remembered: each list's newest change. Then the anime being watched and planned are read in
 * full, with those of the last, this and the next season, and kept: for the upcoming anime and the releases. So are the
 * manga being read, for their new chapters. When that fails, the changes are kept all the same.
 */
final readonly class ReadMyAnimeList
{
    public function __construct(
        private MyAnimeList $myAnimeList,
        private AnimeStore $store,
        private MangaStore $manga,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Source $source): IncomingItems|FetchProblem
    {
        $items = [];
        $state = $source->state;
        foreach (MyAnimeListList::cases() as $list) {
            $key = "{$list->value}UpdatedAt";
            $since = $state[$key] ?? null;
            $changed = $this->myAnimeList->changed($list, is_string($since) ? $since : null);
            if ($changed instanceof FetchProblem) {
                return $changed;
            }
            foreach ($changed->items as $item) {
                $items[] = $item;
                $updatedAt = $item->fields['updatedAt'][0] ?? null;
                if (is_string($updatedAt) && (!is_string($state[$key] ?? null) || $updatedAt > $state[$key])) {
                    $state[$key] = $updatedAt;
                }
            }
        }

        return new IncomingItems($items, $state, $this->keepAnime() ?? $this->keepManga());
    }

    private function keepManga(): ?FetchProblem
    {
        $reading = $this->myAnimeList->reading();
        if ($reading instanceof FetchProblem) {
            return $reading;
        }
        $this->manga->follow($reading);

        return null;
    }

    private function keepAnime(): ?FetchProblem
    {
        $season = AnimeSeason::at($this->clock->now());
        $kept = [];
        foreach ([$season->previous(), $season, $season->next()] as $one) {
            $anime = $this->myAnimeList->season($one);
            if ($anime instanceof FetchProblem) {
                return $anime;
            }
            $kept += array_column($anime, null, 'id');
        }
        foreach (AnimeListStatus::cases() as $status) {
            $anime = $this->myAnimeList->listed($status);
            if ($anime instanceof FetchProblem) {
                return $anime;
            }
            $kept = array_column($anime, null, 'id') + $kept;
        }
        $this->store->replace(array_values($kept));

        return null;
    }
}
