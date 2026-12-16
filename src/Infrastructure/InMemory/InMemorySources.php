<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Application\ListSources\ReadModel\SourcePage;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\ItemLink;
use App\Domain\KeepCount;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceName;
use App\Domain\Sources;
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
     * The coded source `imdb` as the migration adds it (`migrations/003-exports.sql`): off, daily,
     * keeping 30 exports. The tests' container adds it, as the database has it.
     */
    public function addImdb(DateTimeImmutable $at): Source
    {
        $source = new Source(
            '01a28000-0000-7000-8000-000000000001',
            SourceName::from('imdb') instanceof SourceName ? SourceName::from('imdb') : throw new LogicException('imdb'),
            SourceKind::Imdb,
            false,
            FetchInterval::from(86400) instanceof FetchInterval ? FetchInterval::from(86400) : throw new LogicException('daily'),
            KeepCount::from(30) instanceof KeepCount ? KeepCount::from(30) : throw new LogicException('30'),
            null,
            ItemLink::Link,
            false,
            $at,
        );
        $this->sources[$source->id] = $source;

        return $source;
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
        return array_values($this->sources);
    }

    public function save(Source $source): void
    {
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
