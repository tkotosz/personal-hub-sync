<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Domain\CinemaFilm;
use App\Domain\CinemaFilms;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Items;
use App\Domain\MovieName;
use App\Domain\MovieUpload;
use App\Domain\MovieUploads;
use App\Domain\ScheduledFilm;
use App\Domain\SeenTrailers;
use App\Domain\Source;
use App\Domain\SourceName;
use App\Domain\Sources;
use App\Domain\Trailer;
use App\Domain\WaitedMovie;
use App\Domain\WaitedMovies;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryMovieUploads;
use App\Infrastructure\InMemory\InMemorySources;
use App\Infrastructure\InMemory\InMemoryWaitedMovies;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresCinemaFilms;
use App\Infrastructure\Postgres\PostgresItems;
use App\Infrastructure\Postgres\PostgresMovieUploads;
use App\Infrastructure\Postgres\PostgresSources;
use App\Infrastructure\Postgres\PostgresWaitedMovies;
use App\Presentation\Cli\Worker\Fetches;
use App\Tests\TestContainer;
use Closure;
use DateTimeImmutable as NativeDateTimeImmutable;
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
 * A contract test: the movies waited for and the uploads kept, in memory and in PostgreSQL (when `TEST_DATABASE_URL`
 * is set, in a schema of its own). In PostgreSQL also the whole fetch, as the worker makes it.
 */
final class WaitedMoviesTest extends TestCase
{
    private static ?PDO $pdo = null;

    protected function tearDown(): void
    {
        self::$pdo?->exec('DROP SCHEMA IF EXISTS movies_test CASCADE');
        self::$pdo = null;
    }

    /** @return iterable<string, array{Closure(): WaitedMovies}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): WaitedMovies => new InMemoryWaitedMovies()];
        yield 'PostgreSQL' => [static fn (): WaitedMovies => new PostgresWaitedMovies(self::postgres())];
    }

    /** @param Closure(): WaitedMovies $adapter */
    #[DataProvider('stores')]
    public function testTheMoviesKeptAreTheOnesGivenLastByNumber(Closure $adapter): void
    {
        $store = $adapter();
        self::assertSame([], $store->all());

        $bare = new WaitedMovie('tt9000002', 'River Song', 'River Song', null);
        $whole = new WaitedMovie(
            'tt9000001',
            'Paper Kites',
            'Papierdrachen',
            2026,
            'Papírsárkányok',
            [new MovieName('Papírsárkányok', true), new MovieName('Paper Kites', false)],
            new DateTimeImmutable('2026-12-20T10:00:00.5Z'),
            '2027-01-07',
            'Sárkányok',
            'Paper.Kites.2026.1080p.HuN-GROUP',
            'https://ncore.example/1',
            new SeenTrailers([
                new Trailer('made-up-001', 'Trailer', 'en', new DateTimeImmutable('2026-11-01T14:00:00Z'), false),
                new Trailer('made-up-002', 'Előzetes', 'hu', new DateTimeImmutable('2026-11-02T14:00:00Z'), true),
            ], new DateTimeImmutable('2026-12-20T11:00:00.5Z')),
        );
        $store->replace([$bare, $whole]);
        self::assertEquals([$whole, $bare], $store->all());

        $store->replace([$bare]);
        self::assertEquals([$bare], $store->all());
    }

    /** @return iterable<string, array{Closure(): array{Sources, Items, MovieUploads}}> */
    public static function uploads(): iterable
    {
        yield 'in memory' => [static function (): array {
            $items = new InMemoryItems();
            $sources = new InMemorySources($items);
            $sources->addCoded(new DateTimeImmutable('2026-12-01T10:00:00Z'));

            return [$sources, $items, new InMemoryMovieUploads($items)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::postgres();

            return [new PostgresSources($pdo), self::items($pdo), new PostgresMovieUploads($pdo)];
        }];
    }

    /** @param Closure(): array{Sources, Items, MovieUploads} $adapters */
    #[DataProvider('uploads')]
    public function testTheUploadsAreTheMoviesInHungarianHdKeptFromNCoreOldestFirst(Closure $adapters): void
    {
        [$sources, $items, $uploads] = $adapters();
        $at = new DateTimeImmutable('2026-12-20T10:00:00Z');
        $hd = 'Film (HUN HD)';
        $items->keepNew(self::source($sources, 'ncore'), new IncomingItems([
            self::upload('3', 'River Song 1080p', $hd, null),
            self::upload('2', 'River Song', 'Film (HUN SD)', $at),
            self::upload('1', 'Paper Kites 1080p', $hd, $at->modify('-1 hour')),
        ]), $at);
        $items->keepNew(self::source($sources, 'steam'), new IncomingItems([
            self::upload('1', 'Wind Rose 1080p', $hd, $at),
        ]), $at);

        self::assertEquals([
            MovieUpload::from('Paper Kites 1080p', $hd, 'https://ncore.example/1', $at->modify('-1 hour')),
            // no time of its own: when it was first seen
            MovieUpload::from('River Song 1080p', $hd, 'https://ncore.example/3', $at->modify('+2 milliseconds')),
        ], $uploads->kept());
    }

    public function testAFetchTellsOfAMovieAndKeepsWhatItFoundTogether(): void
    {
        $pdo = self::postgres();
        $items = self::items($pdo);
        $sources = new PostgresSources($pdo);
        $store = new PostgresWaitedMovies($pdo);
        $films = new PostgresCinemaFilms($pdo);
        $container = TestContainer::create([
            PDO::class => $pdo,
            Items::class => $items,
            ListedItems::class => $items,
            Sources::class => $sources,
            ListedSources::class => $sources,
            WaitedMovies::class => $store,
            MovieUploads::class => new PostgresMovieUploads($pdo),
            CinemaFilms::class => $films,
        ]);
        $clock = $container->get(ClockInterface::class);
        $source = $sources->find(WaitedMovies::SOURCE_ID);
        self::assertNotNull($source);
        self::assertSame([false, false, 3600], [$source->enabled, $source->announcing, $source->interval->seconds()]);
        self::assertSame(1000, self::source($sources, 'ncore')->keep->count());

        $store->replace([new WaitedMovie('tt9000001', 'Paper Kites', 'Paper Kites', 2026)]);
        $fetches = new Fetches($container->get(Pipelines::class), $clock, new NullLogger());
        $sources->save($source->askedToFetch());
        $fetches->due(null, worker: $pdo);
        self::assertTrue($sources->find(WaitedMovies::SOURCE_ID)?->announcing, 'the first fetch told nothing');

        $pdo->beginTransaction();
        $films->replace([new CinemaFilm('tt9000001', new ScheduledFilm(
            'Paper Kites',
            'Papírsárkányok',
            '2026-12-18',
            [],
            'Example Film',
            null,
            'tt9000001',
        ))]);
        $pdo->commit();
        $items->keepNew(self::source($sources, 'ncore'), new IncomingItems([
            self::upload('1', 'Papírsárkányok 1080p', 'Film (HUN HD)', $clock->now()),
        ]), $clock->now());
        $loadedBefore = $sources->find(WaitedMovies::SOURCE_ID);
        $sources->save($loadedBefore->askedToFetch());
        $fetches->due(null, worker: $pdo);
        // a second one finds nothing new
        $sources->save($loadedBefore->askedToFetch());
        $fetches->due(null, worker: $pdo);

        self::assertSame(
            ['tt9000001:opens:2026-12-18', 'tt9000001:download'],
            self::column($pdo, "SELECT source_item_id FROM items WHERE source_item_id LIKE 'tt%' ORDER BY id"),
        );
        self::assertCount(2, self::column($pdo, 'SELECT * FROM outbox'));
        self::assertSame(['2026-12-18'], self::column($pdo, 'SELECT opens_on FROM waited_movies'));
        self::assertSame(['Papírsárkányok 1080p'], self::column($pdo, 'SELECT release FROM waited_movies'));
        self::assertFalse($sources->find(WaitedMovies::SOURCE_ID)?->fetchAsked);
    }

    private static function upload(
        string $id,
        string $title,
        string $category,
        ?NativeDateTimeImmutable $at,
    ): IncomingItem {
        $url = "https://ncore.example/$id";

        return new IncomingItem($url, $title, $url, $at, ['category' => [$category]]);
    }

    private static function items(PDO $pdo): PostgresItems
    {
        return new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
    }

    private static function source(Sources $sources, string $name): Source
    {
        $sourceName = SourceName::from($name);

        return ($sourceName instanceof SourceName ? $sources->named($sourceName) : null)
            ?? throw new LogicException("No source $name");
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
            'DROP SCHEMA IF EXISTS movies_test CASCADE; CREATE SCHEMA movies_test; SET search_path TO movies_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
