<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\EvenTitle;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Manga;
use App\Domain\MangaSeries;
use App\Domain\MangaStore;
use App\Domain\MangaUpdates;
use App\Domain\NewChapters;
use App\Domain\Source;
use Psr\Clock\ClockInterface;

/**
 * The new chapters of the manga the owner is reading, as MangaUpdates has them. A manga is first searched for by its
 * titles, a few a fetch, and again after a week when it was not found. When MangaUpdates stops answering, what was
 * found until then counts, and the rest is for the next fetch.
 */
final readonly class ReadManga
{
    private const int SEARCHES_A_FETCH = 20;
    private const int TITLES_TRIED = 3;
    private const int MOST_CANDIDATES = 10;

    public function __construct(
        private MangaStore $store,
        private MangaUpdates $mangaUpdates,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Source $source): IncomingItems
    {
        $now = $this->clock->now();
        $problem = null;
        $searches = 0;
        $changed = [];
        $items = [];
        foreach ($this->store->all() as $manga) {
            if ($searches < self::SEARCHES_A_FETCH && $manga->needsSearch($now)) {
                $searches++;
                $found = $this->search($manga);
                if ($found instanceof FetchProblem) {
                    $problem = $found;
                    break;
                }
                $manga = $manga->searched($found, $now);
                $changed[$manga->id] = $manga;
            }
            if ($manga->series === null) {
                continue;
            }
            $releases = $this->mangaUpdates->releases($manga->series->id);
            if ($releases instanceof FetchProblem) {
                $problem = $releases;
                break;
            }
            $new = $manga->newAmong($releases);
            if ($new !== null) {
                $items[] = self::item($manga, $manga->series, $new);
            }
            $changed[$manga->id] = $manga->released($releases);
        }
        $this->store->keep(array_values($changed));

        return new IncomingItems($items, $source->state, $problem);
    }

    /** @return list<MangaSeries>|FetchProblem what its titles give, up to the first one that finds it */
    private function search(Manga $manga): array|FetchProblem
    {
        $titles = [];
        foreach ($manga->names as $name) {
            $titles[EvenTitle::of($name)] ??= $name;
        }
        unset($titles['']);
        $all = [];
        foreach (array_slice(array_values($titles), 0, self::TITLES_TRIED) as $title) {
            $found = $this->mangaUpdates->search($title);
            if ($found instanceof FetchProblem) {
                return $found;
            }
            if ($manga->theOneAmong($found) !== null) {
                return $found;
            }
            $all += array_column(array_slice($found, 0, self::MOST_CANDIDATES), null, 'id');
        }

        return array_values($all);
    }

    private static function item(Manga $manga, MangaSeries $series, NewChapters $new): IncomingItem
    {
        return new IncomingItem(
            "{$manga->id}:{$new->last}",
            "{$manga->shownTitle()}, {$new->text()}",
            $series->url,
            $new->release->at,
            [
                'malId' => [(string) $manga->id],
                'manga' => [$manga->shownTitle()],
                'originalTitle' => [$manga->title],
                'chapter' => [(string) $new->last],
                'release' => [$new->release->chapter],
                ...($new->release->groups === [] ? [] : ['group' => $new->release->groups]),
                'read' => [(string) $manga->chaptersRead],
            ],
        );
    }
}
