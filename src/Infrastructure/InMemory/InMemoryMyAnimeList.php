<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\AnimeSeason;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Manga;
use App\Domain\MyAnimeList;
use App\Domain\MyAnimeListList;
use Safe\DateTimeImmutable;

/**
 * The owner's MyAnimeList lists in memory: for the application tests, which set entries
 * (`entry()`: a title, its status, score and progress, and when it last changed). `asked` lists
 * what each read asked for: the list and since when.
 */
final class InMemoryMyAnimeList implements MyAnimeList
{
    /** @var array<string, array<int, array{string, string, int, int, string}>> by list, by id */
    private array $entries = ['anime' => [], 'manga' => []];

    /** @var list<string> */
    public array $asked = [];

    /** @var list<Anime> the anime on the owner's list */
    public array $anime = [];

    /** @var list<Manga> the manga being read */
    public array $manga = [];

    /** @var array<string, list<Anime>> by season, such as `winter 2027` */
    public array $seasons = [];

    /** what reading the seasons gives instead of them */
    public ?FetchProblem $seasonsProblem = null;

    public function entry(
        MyAnimeListList $list,
        int $id,
        string $title,
        string $status,
        int $score,
        int $progress,
        string $updatedAt,
    ): void {
        $this->entries[$list->value][$id] = [$title, $status, $score, $progress, $updatedAt];
    }

    public function changed(MyAnimeListList $list, ?string $since): IncomingItems
    {
        $this->asked[] = "$list->value since " . ($since ?? 'ever');
        $entries = $this->entries[$list->value];
        uasort($entries, static fn (array $a, array $b): int => strcmp($b[4], $a[4]));
        $items = [];
        foreach ($entries as $id => [$title, $status, $score, $progress, $updatedAt]) {
            if ($since !== null && $updatedAt < $since) {
                break;
            }
            $items[] = new IncomingItem(
                "$list->value:$id@$updatedAt",
                $title,
                "https://myanimelist.net/$list->value/$id",
                new DateTimeImmutable($updatedAt),
                [
                    'kind' => [$list->value],
                    'malId' => [(string) $id],
                    'title' => [$title],
                    'status' => [$status],
                    'score' => [(string) $score],
                    'progress' => [(string) $progress],
                    'updatedAt' => [$updatedAt],
                ],
            );
        }

        return new IncomingItems($items);
    }

    public function listed(AnimeListStatus $status): array
    {
        return array_values(array_filter($this->anime, static fn (Anime $one): bool => $one->list === $status));
    }

    public function reading(): array
    {
        return $this->manga;
    }

    public function season(AnimeSeason $season): array|FetchProblem
    {
        return $this->seasonsProblem ?? $this->seasons["{$season->name()} {$season->year}"] ?? [];
    }
}
