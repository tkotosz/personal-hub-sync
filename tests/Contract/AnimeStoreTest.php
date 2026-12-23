<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\AnimeStore;
use App\Domain\AnimeUpload;
use App\Domain\AnimeUploads;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use App\Domain\Items;
use App\Domain\KeepCount;
use App\Domain\ReleaseName;
use App\Domain\Source;
use App\Domain\SourceName;
use App\Domain\Sources;
use App\Infrastructure\InMemory\InMemoryAnimeStore;
use App\Infrastructure\InMemory\InMemoryAnimeUploads;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemorySources;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresAnimeStore;
use App\Infrastructure\Postgres\PostgresAnimeUploads;
use App\Infrastructure\Postgres\PostgresItems;
use App\Infrastructure\Postgres\PostgresSources;
use App\Presentation\Cli\Worker\Fetches;
use App\Tests\TestContainer;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;
use Turnout\Pipelines;

/**
 * A contract test: the anime, the names they are uploaded under and the uploads kept, in memory and in PostgreSQL
 * (when `TEST_DATABASE_URL` is set, in a schema of its own). In PostgreSQL also the whole
 * fetch, as the worker makes it.
 */
final class AnimeStoreTest extends TestCase
{
    private static ?PDO $pdo = null;

    protected function tearDown(): void
    {
        self::$pdo?->exec('DROP SCHEMA IF EXISTS anime_test CASCADE');
        self::$pdo = null;
    }

    /** @return iterable<string, array{Closure(): AnimeStore}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): AnimeStore => new InMemoryAnimeStore()];
        yield 'PostgreSQL' => [static fn (): AnimeStore => new PostgresAnimeStore(self::postgres())];
    }

    /** @param Closure(): AnimeStore $adapter */
    #[DataProvider('stores')]
    public function testTheAnimeKeptAreTheOnesGivenLastById(Closure $adapter): void
    {
        $store = $adapter();
        self::assertSame([], $store->all());

        $movie = new Anime(9, 'Yuki Machi', null, ['Yuki Machi'], 'movie', null, null, true);

        $store->replace([$movie, self::harborStars()]);
        self::assertEquals([self::harborStars(), $movie], $store->all());

        $store->replace([$movie]);
        self::assertEquals([$movie], $store->all());
    }

    /** @param Closure(): AnimeStore $adapter */
    #[DataProvider('stores')]
    public function testNamesAreSeenChosenAndForgotten(Closure $adapter): void
    {
        $store = $adapter();
        $early = new DateTimeImmutable('2026-11-01T10:00:00Z');
        $late = new DateTimeImmutable('2026-12-20T10:00:00Z');

        $store->see([
            new ReleaseName('Starport', null, $early),
            new ReleaseName('Hoshi no Minato', 7, $early),
            new ReleaseName('Nowhere', null, $early),
        ], $early);
        $store->choose('Starport', 9, $late);
        self::assertEquals([
            new ReleaseName('Hoshi no Minato', 7, $early),
            new ReleaseName('Nowhere', null, $early),
            new ReleaseName('Starport', 9, $early, true),
        ], $store->names());

        // the choice stays whatever is found, another name for that anime takes its place, the rest is forgotten
        $store->see([new ReleaseName('Starport', null, $late), new ReleaseName('Hoshi no Minato', 7, $late)], $late);
        self::assertEquals([
            new ReleaseName('Hoshi no Minato', 7, $late),
            new ReleaseName('Starport', 9, $late, true),
        ], $store->names());
        $store->choose('Hoshi no Minato', 9, $late);
        self::assertEquals([
            new ReleaseName('Hoshi no Minato', 9, $late, true),
            new ReleaseName('Starport', null, $late),
        ], $store->names());
    }

    /** @return iterable<string, array{Closure(): array{Sources, Items, AnimeUploads}}> */
    public static function uploads(): iterable
    {
        yield 'in memory' => [static function (): array {
            $items = new InMemoryItems();

            return [new InMemorySources($items), $items, new InMemoryAnimeUploads($items)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::postgres();

            return [new PostgresSources($pdo), self::items($pdo), new PostgresAnimeUploads($pdo)];
        }];
    }

    /** @param Closure(): array{Sources, Items, AnimeUploads} $adapters */
    #[DataProvider('uploads')]
    public function testTheUploadsAreTheEpisodesKeptFromNyaaOldestFirst(Closure $adapters): void
    {
        [$sources, $items, $uploads] = $adapters();
        $at = new DateTimeImmutable('2026-12-20T10:00:00Z');
        $first = '[SubsPlease] Hoshi no Minato - 10 (1080p) [A1B2C3D4].mkv';
        $second = '[SubsPlease] Starport - 02 (1080p) [A1B2C3D4].mkv';
        $items->keepNew(self::feed($sources, 'nyaa', $at), new IncomingItems([
            new IncomingItem('3', $second, null, null),
            new IncomingItem('2', '[Others] Hoshi no Minato - 10', 'https://nyaa.example/view/2', $at),
            new IncomingItem('1', $first, 'https://nyaa.example/view/1', $at->modify('-1 hour')),
        ]), $at);
        $items->keepNew(self::feed($sources, 'telex', $at), new IncomingItems([
            new IncomingItem('1', $second, null, $at),
        ]), $at);

        self::assertEquals([
            AnimeUpload::from($first, 'https://nyaa.example/view/1', $at->modify('-1 hour')),
            // no time of its own: when it was first seen
            AnimeUpload::from($second, null, $at->modify('+2 milliseconds')),
        ], $uploads->kept());
    }

    public function testAFetchTellsOfAnEpisodeAndKeepsWhatItSawTogether(): void
    {
        $pdo = self::postgres();
        $items = self::items($pdo);
        $sources = new PostgresSources($pdo);
        $store = new PostgresAnimeStore($pdo);
        $container = TestContainer::create([
            PDO::class => $pdo,
            Items::class => $items,
            ListedItems::class => $items,
            Sources::class => $sources,
            ListedSources::class => $sources,
            AnimeStore::class => $store,
            AnimeUploads::class => new PostgresAnimeUploads($pdo),
        ]);
        $clock = $container->get(ClockInterface::class);
        $source = $sources->find(AnimeStore::SOURCE_ID);
        self::assertNotNull($source);
        self::assertSame([false, false, 3600], [$source->enabled, $source->announcing, $source->interval->seconds()]);
        $myAnimeList = $sources->named(self::sourceName('myanimelist'));
        self::assertSame(3600, $myAnimeList?->interval->seconds());

        $store->replace([self::harborStars(AnimeListStatus::Planned)]);
        $nyaa = self::feed($sources, 'nyaa', new DateTimeImmutable('2026-12-16T08:00:00Z'));
        $fetches = new Fetches($container->get(Pipelines::class), $clock, new NullLogger());
        $sources->save($source->askedToFetch());
        $fetches->due(null, worker: $pdo);
        self::assertTrue($sources->find(AnimeStore::SOURCE_ID)?->announcing, 'the first fetch filled the store');

        $items->keepNew($nyaa, new IncomingItems([new IncomingItem(
            '1',
            '[SubsPlease] Harbor Stars - 01 (1080p) [A1B2C3D4].mkv',
            'https://nyaa.example/view/1',
            $clock->now(),
        )]), $clock->now());
        $loadedBefore = $sources->find(AnimeStore::SOURCE_ID);
        $sources->save($loadedBefore->askedToFetch());
        $fetches->due(null, worker: $pdo);

        self::assertSame(['7:1'], self::column($pdo, "SELECT source_item_id FROM items WHERE title LIKE '%episode 1'"));
        self::assertCount(1, self::column($pdo, 'SELECT * FROM outbox'));
        self::assertSame([7], self::column($pdo, 'SELECT anime_id FROM anime_release_names'));
        $fetched = $sources->find(AnimeStore::SOURCE_ID);
        self::assertSame([['told:7' => '1'], false], [$fetched?->state, $fetched?->fetchAsked]);

        // a rule asks for a fetch with what it read before: what the worker remembers stays
        $sources->save($loadedBefore->askedToFetch());
        $asked = $sources->find(AnimeStore::SOURCE_ID);
        self::assertSame([['told:7' => '1'], true], [$asked?->state, $asked?->fetchAsked]);
    }

    private static function harborStars(AnimeListStatus $list = AnimeListStatus::Watching): Anime
    {
        return new Anime(
            7,
            'Hoshi no Minato',
            'Harbor Stars',
            ['Hoshi no Minato', 'Harbor Stars', '星の港'],
            'tv',
            '2026-12',
            '2027-03-21',
            false,
            $list,
            9,
        );
    }

    private static function items(PDO $pdo): PostgresItems
    {
        return new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
    }

    private static function feed(Sources $sources, string $name, DateTimeImmutable $at): Source
    {
        $url = FeedUrl::from("https://$name.example/rss");
        $interval = FetchInterval::from(900);
        $keep = KeepCount::from(200);
        if (!$url instanceof FeedUrl || !$interval instanceof FetchInterval || !$keep instanceof KeepCount) {
            throw new LogicException('No valid feed');
        }

        return $sources->addFeed(self::sourceName($name), $url, ItemLink::Guid, $interval, $keep, $at);
    }

    private static function sourceName(string $name): SourceName
    {
        $sourceName = SourceName::from($name);

        return $sourceName instanceof SourceName ? $sourceName : throw new LogicException("$name is no name");
    }

    /**
     * @return list<mixed>
     * @phpstan-impure
     */
    private static function column(PDO $pdo, string $sql): array
    {
        $query = $pdo->prepare($sql);
        $query->execute();

        return array_values($query->fetchAll(PDO::FETCH_COLUMN));
    }

    private static function postgres(): PDO
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS anime_test CASCADE; CREATE SCHEMA anime_test; SET search_path TO anime_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
