<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\MyAnimeList;
use App\Domain\MyAnimeListList;
use App\Domain\Source;

/**
 * A MyAnimeList source read: both lists, each from the newest change the last fetch saw (all of
 * them the first time). An entry changed again is a new item (its version is in its id); one seen
 * before is not. What is remembered: each list's newest change.
 */
final readonly class ReadMyAnimeList
{
    public function __construct(private MyAnimeList $myAnimeList)
    {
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

        return new IncomingItems($items, $state);
    }
}
