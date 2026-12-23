<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Application\Shared\ById;
use App\Domain\CinemaEdition;
use App\Domain\CinemaFilm;
use App\Domain\CinemaFilms;
use App\Domain\CinemaSchedule;
use App\Domain\Items;
use App\Domain\ScheduledFilm;
use App\Domain\Sources;
use App\Infrastructure\InMemory\InMemoryCinemaFilms;
use App\Infrastructure\InMemory\InMemoryCinemaSchedule;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresCinemaFilms;
use App\Infrastructure\Postgres\PostgresItems;
use App\Infrastructure\Postgres\PostgresSources;
use App\Presentation\Cli\Worker\Fetches;
use App\Tests\TestContainer;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;
use Turnout\Pipelines;

/**
 * A contract test: the films of the cinema calendar in memory and in PostgreSQL (when `TEST_DATABASE_URL` is set, in a
 * schema of its own). In PostgreSQL also the whole fetch, as the worker makes it: the calendar, the items, the
 * events and the source's status change together or not at all.
 */
final class CinemaFilmsTest extends TestCase
{
    private static ?PDO $pdo = null;

    protected function tearDown(): void
    {
        self::$pdo?->exec('DROP SCHEMA IF EXISTS cinema_test CASCADE');
        self::$pdo = null;
    }

    /** @return iterable<string, array{Closure(): CinemaFilms}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): CinemaFilms => new InMemoryCinemaFilms()];
        yield 'PostgreSQL' => [static function (): CinemaFilms {
            $pdo = self::postgres();
            $pdo->beginTransaction();

            return new PostgresCinemaFilms($pdo);
        }];
    }

    /** @param Closure(): CinemaFilms $adapter */
    #[DataProvider('adapters')]
    public function testTheFilmsKeptAreTheOnesGivenLastByDayAndKey(Closure $adapter): void
    {
        $films = $adapter();
        self::assertSame([], $films->all());

        $moon = new CinemaFilm('tt9000001', new ScheduledFilm(
            'Moon Rider',
            'Holdlovas',
            '2027-01-14',
            ['Drama', 'Sci-Fi'],
            'Example Film',
            '12',
            'tt9000001',
        ), false, '2027-01-14');
        $boat = new CinemaFilm(
            'paper boat | example film',
            new ScheduledFilm('Paper Boat', null, '2027-01-14', [], 'Example Film', null, null),
        );
        $owl = new CinemaFilm('tt9000004', new ScheduledFilm('Owl', null, '2026-12-30', [], '', null, 'tt9000004'));

        $films->replace([$moon, $boat, $owl]);
        self::assertEquals([$owl, $boat, $moon], $films->all());

        $films->replace([$moon->listedAs($boat->film)]);
        self::assertEquals([$moon->listedAs($boat->film)], $films->all());
    }

    /** @param Closure(): CinemaFilms $adapter */
    #[DataProvider('adapters')]
    public function testThePastFilmsAreKeptBesideTheCalendar(Closure $adapter): void
    {
        $films = $adapter();
        self::assertSame([], $films->past());

        $moon = new ScheduledFilm('Moon Rider', 'Holdlovas', '2026-11-26', ['Drama'], 'Example', '12', 'tt9000001');
        $boat = new ScheduledFilm('Paper Boat', null, '2026-11-26', [], '', null, null);
        $owl = new ScheduledFilm('Owl', null, '2025-01-02', [], '', null, 'tt9000004');

        // the schedule may list a film twice
        $films->replacePast([$boat, $moon, $owl, $owl]);
        self::assertEquals([$owl, $owl, $moon, $boat], $films->past());
        self::assertSame([], $films->all());

        $films->replacePast([$boat]);
        self::assertEquals([$boat], $films->past());
    }

    public function testThePastFilmsChangeOnlyInTheFetchsTransaction(): void
    {
        $films = new PostgresCinemaFilms(self::postgres());

        $this->expectException(RuntimeException::class);
        $films->replacePast([]);
    }

    public function testTheFilmsChangeOnlyInTheFetchsTransaction(): void
    {
        $films = new PostgresCinemaFilms(self::postgres());

        $this->expectException(RuntimeException::class);
        $films->replace([]);
    }

    public function testAFetchChangesTheCalendarItemsEventsAndStatusTogether(): void
    {
        $pdo = self::postgres();
        $items = new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $sources = new PostgresSources($pdo);
        $container = TestContainer::create([
            PDO::class => $pdo,
            Items::class => $items,
            ListedItems::class => $items,
            Sources::class => $sources,
            ListedSources::class => $sources,
            CinemaFilms::class => new PostgresCinemaFilms($pdo),
        ]);
        $schedule = $container->get(InMemoryCinemaSchedule::class);
        $clock = $container->get(ClockInterface::class);
        $film = static fn (int $id, string $day): ScheduledFilm
            => new ScheduledFilm("Film $id", null, $day, ['Drama'], 'Example Film', null, "tt900000$id");
        $source = $sources->find(CinemaSchedule::SOURCE_ID);
        self::assertNotNull($source);
        self::assertSame([false, true, 43200], [$source->enabled, $source->announcing, $source->interval->seconds()]);

        // asked for from the admin app: made by the worker, though the source is off
        $sources->save($source->askedToFetch());
        $schedule->published = new CinemaEdition('1', $clock->now(), [$film(1, '2026-12-17'), $film(2, '2027-02-04')]);
        $fetches = new Fetches($container->get(Pipelines::class), $clock, new NullLogger());
        $fetches->due(null);
        self::assertSame([], self::kept($pdo), 'only the main worker, with its lock, fetches it');
        $fetches->due(null, worker: $pdo);

        self::assertCount(2, self::kept($pdo));
        self::assertSame(['OPENS tt9000001@2026-12-17'], self::column($pdo, 'SELECT source_item_id FROM items'));
        self::assertCount(1, self::column($pdo, 'SELECT * FROM outbox'));
        $fetched = $sources->find(CinemaSchedule::SOURCE_ID);
        self::assertSame('1', $fetched->state['edition'] ?? null);
        self::assertFalse($fetched?->fetchAsked);

        // the owner changes a setting on a page loaded before: what the worker remembers stays
        $sources->save($source);
        self::assertSame('1', $sources->find(CinemaSchedule::SOURCE_ID)?->state['edition'] ?? null);

        // outside the worker's transaction nothing changes
        $schedule->published = new CinemaEdition('2', $clock->now(), [$film(2, '2027-02-11'), $film(3, '2027-02-11')]);
        self::assertNotInstanceOf(
            Fetched::class,
            $container->get(Pipelines::class)->run(FetchSource::class, new ById(CinemaSchedule::SOURCE_ID)),
        );
        self::assertCount(2, self::kept($pdo));
        self::assertCount(1, self::column($pdo, 'SELECT * FROM outbox'));
    }

    /**
     * @return list<CinemaFilm>
     * @phpstan-impure
     */
    private static function kept(PDO $pdo): array
    {
        return new PostgresCinemaFilms($pdo)->all();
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
            'DROP SCHEMA IF EXISTS cinema_test CASCADE; CREATE SCHEMA cinema_test; SET search_path TO cinema_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
