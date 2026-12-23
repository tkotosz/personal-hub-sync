<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Application\ListSources\ReadModel\SourcePage;
use App\Domain\AnimeStore;
use App\Domain\CinemaSchedule;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\Goodreads;
use App\Domain\ItemLink;
use App\Domain\KeepCount;
use App\Domain\MangaStore;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceName;
use App\Domain\Sources;
use App\Domain\Takeouts;
use App\Domain\Teletal;
use App\Domain\Tmdb;
use App\Domain\WaitedMovies;
use App\Domain\YouTube;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use LogicException;

/** The sources in memory: for the application tests. Deleting one forgets its items, as the database does. */
final class InMemorySources implements Sources, ListedSources
{
    /** @var array<string, Source> by id, oldest first */
    private array $sources = [];

    public function __construct(private readonly InMemoryItems $items)
    {
    }

    public function addFeed(
        SourceName $name,
        FeedUrl $url,
        ItemLink $itemLink,
        FetchInterval $interval,
        KeepCount $keep,
        DateTimeImmutable $at,
    ): Source {
        $source = new Source(
            Uuid7::at($at),
            $name,
            SourceKind::Feed,
            true,
            $interval,
            $keep,
            $url,
            $itemLink,
            false,
            $at,
        );
        $this->sources[$source->id] = $source;

        return $source;
    }

    /**
     * The coded sources as the migrations add them (`migrations/003-exports.sql`,
     * `004-myanimelist.sql`, `005-steam.sql`): off, daily; `imdb` keeping 30 exports, `myanimelist`
     * and `steam` 1000 versions. Added by 006, nCore keeps 1000 releases and runs every 15 minutes.
     * The tests' container adds them, as the database has them.
     */
    public function addCoded(DateTimeImmutable $at): void
    {
        $this->addOne('01a28000-0000-7000-8000-000000000001', 'imdb', SourceKind::Imdb, 30, $at);
        $this->addOne('01a28000-0000-7000-8000-000000000002', 'myanimelist', SourceKind::MyAnimeList, 1000, $at);
        $this->addOne('01a28000-0000-7000-8000-000000000003', 'steam', SourceKind::Steam, 1000, $at);
        $this->addOne('01a28000-0000-7000-8000-000000000004', 'ncore', SourceKind::NCore, 1000, $at);
        $this->addOne('01a28000-0000-7000-8000-000000000005', 'imdbdiscovery', SourceKind::Discovery, 200, $at);
        $this->addOne(Goodreads::SOURCE_ID, 'goodreads', SourceKind::Goodreads, 30, $at);
        $this->addOne(YouTube::SOURCE_ID, 'youtube', SourceKind::YouTube, 1000, $at);
        $this->addOne(Tmdb::SOURCE_ID, 'tmdb', SourceKind::Tmdb, 1, $at);
        $this->addOne(Takeouts::SOURCE_ID, 'takeout', SourceKind::Takeout, 30, $at);
        $this->addOne(CinemaSchedule::SOURCE_ID, 'hucinema', SourceKind::HuCinema, 200, $at);
        $this->addOne(AnimeStore::SOURCE_ID, 'anime', SourceKind::Anime, 200, $at);
        $this->addOne(WaitedMovies::SOURCE_ID, 'movies', SourceKind::Movies, 200, $at);
        $this->addOne(Teletal::SOURCE_ID, 'teletal', SourceKind::Teletal, 200, $at);
        $this->addOne(MangaStore::SOURCE_ID, 'manga', SourceKind::Manga, 200, $at);
    }

    /** @param non-empty-string $id */
    private function addOne(string $id, string $name, SourceKind $kind, int $keep, DateTimeImmutable $at): void
    {
        $sourceName = SourceName::from($name);
        $interval = FetchInterval::from(match ($kind) {
            SourceKind::NCore => 900,
            SourceKind::YouTube => 7200,
            SourceKind::HuCinema => 43200,
            SourceKind::MyAnimeList, SourceKind::Anime, SourceKind::Movies, SourceKind::Manga => 3600,
            default => 86400,
        });
        $keepCount = KeepCount::from($keep);
        if (
            !$sourceName instanceof SourceName || !$interval instanceof FetchInterval
            || !$keepCount instanceof KeepCount
        ) {
            throw new LogicException("The $name source has no valid settings");
        }
        $this->sources[$id] = new Source(
            $id,
            $sourceName,
            $kind,
            false,
            $interval,
            $keepCount,
            null,
            ItemLink::Link,
            in_array($kind, [SourceKind::Takeout, SourceKind::HuCinema], true),
            $at,
        );
    }

    public function find(string $id): ?Source
    {
        return $this->sources[$id] ?? null;
    }

    public function named(SourceName $name): ?Source
    {
        foreach ($this->sources as $source) {
            if ($source->name->equals($name)) {
                return $source;
            }
        }

        return null;
    }

    public function all(): array
    {
        $all = array_values($this->sources);
        usort($all, static fn (Source $a, Source $b): int => strcmp($a->id, $b->id));

        return $all;
    }

    public function save(Source $source): void
    {
        if ($source->kind === SourceKind::YouTube && $this->sources[$source->id]->enabled !== $source->enabled) {
            $state = $source->state;
            unset($state['next']);
            if (!$source->enabled) {
                $this->items->forget($source->id);
            }
            $source = $source->remembering($source->enabled ? $state : []);
        }
        $this->sources[$source->id] = $source;
    }

    public function delete(Source $source): void
    {
        unset($this->sources[$source->id]);
        $this->items->forget($source->id);
    }

    public function page(int $first, ?string $afterId): SourcePage
    {
        $after = $afterId === null ? $this->all() : array_values(array_filter(
            $this->all(),
            static fn (Source $source): bool => strcmp($source->id, $afterId) > 0,
        ));
        $listed = array_map(fn (Source $source): ListedSource => new ListedSource(
            $source,
            $this->items->countOf($source->id),
            $this->items->newestOf($source->id),
        ), array_slice($after, 0, $first));

        return new SourcePage($listed, count($after) > $first, count($this->sources));
    }

    public function source(string $id): ?ListedSource
    {
        $source = $this->find($id);

        return $source === null ? null : new ListedSource(
            $source,
            $this->items->countOf($id),
            $this->items->newestOf($id),
        );
    }
}
