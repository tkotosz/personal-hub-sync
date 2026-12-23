<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Application\Shared\ById;
use App\Domain\Allergen;
use App\Domain\Items;
use App\Domain\Sources;
use App\Domain\Teletal;
use App\Domain\TeletalCourse;
use App\Domain\TeletalCourseKind;
use App\Domain\TeletalDetails;
use App\Domain\TeletalDish;
use App\Domain\TeletalDishType;
use App\Domain\TeletalMenu;
use App\Domain\TeletalStore;
use App\Domain\TeletalWeek;
use App\Infrastructure\InMemory\InMemoryTeletal;
use App\Infrastructure\InMemory\InMemoryTeletalStore;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresItems;
use App\Infrastructure\Postgres\PostgresSources;
use App\Infrastructure\Postgres\PostgresTeletalStore;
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
 * A contract test: Teletál's menus and details in memory and in PostgreSQL (when `TEST_DATABASE_URL` is set, in a
 * schema of its own). In PostgreSQL also the whole fetch, as the worker makes it, and that Teletál is asked by one
 * request at a time.
 */
final class TeletalStoreTest extends TestCase
{
    private static ?PDO $pdo = null;

    protected function tearDown(): void
    {
        self::$pdo?->exec('DROP SCHEMA IF EXISTS teletal_test CASCADE');
        self::$pdo = null;
    }

    /** @return iterable<string, array{Closure(): TeletalStore}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): TeletalStore => new InMemoryTeletalStore()];
        yield 'PostgreSQL' => [static function (): TeletalStore {
            $pdo = self::postgres();
            $pdo->beginTransaction();

            return new PostgresTeletalStore($pdo);
        }];
    }

    /** @param Closure(): TeletalStore $adapter */
    #[DataProvider('adapters')]
    public function testAMenuIsKeptUntilItsWeekIsOver(Closure $adapter): void
    {
        $store = $adapter();
        self::assertSame([], $store->menus());
        $last = self::menu(2026, 53, 'Bean soup');
        $first = self::menu(2027, 1, 'Corn soup');

        $store->keepMenu($first);
        $store->keepMenu($last);
        self::assertEquals([$last, $first], $store->menus());
        self::assertEquals($first, $store->menu(new TeletalWeek(2027, 1)));
        self::assertNull($store->menu(new TeletalWeek(2027, 2)));

        $changed = self::menu(2027, 1, 'Leek soup');
        $store->keepMenu($changed);
        $store->dropBefore(new TeletalWeek(2027, 1));
        self::assertEquals([$changed], $store->menus());
    }

    /** @param Closure(): TeletalStore $adapter */
    #[DataProvider('adapters')]
    public function testDetailsAreKeptUntilTheirWeekIsOverOrItsMenuChanges(Closure $adapter): void
    {
        $store = $adapter();
        $week = new TeletalWeek(2027, 1);
        $photo = 'https://www.teletal.hu/etel_kepek/a.jpg';
        $full = new TeletalDetails([
            new TeletalCourse('Soup', 200.5, TeletalCourseKind::Soup, $photo, [Allergen::Egg], 'víz, tojás'),
            new TeletalCourse('Rice', 0, null, null, [], null),
            new TeletalCourse('Cake', 300, TeletalCourseKind::Dessert, null, null, null),
        ]);
        self::assertNull($store->details($week, 1, 'Q'));

        $store->keepDetails($week, 1, 'Q', $full);
        $store->keepDetails($week, 2, 'Q', new TeletalDetails([]));
        $store->keepDetails(new TeletalWeek(2027, 2), 1, 'Q', new TeletalDetails([]));
        self::assertEquals($full, $store->details($week, 1, 'Q'));
        self::assertEquals(new TeletalDetails([]), $store->details($week, 2, 'Q'));
        self::assertNull($store->details($week, 1, 'P'));

        $store->keepMenu(self::menu(2027, 1, 'Corn soup'));
        self::assertNull($store->details($week, 1, 'Q'));
        self::assertNotNull($store->details(new TeletalWeek(2027, 2), 1, 'Q'));
        $store->dropBefore(new TeletalWeek(2027, 3));
        self::assertNull($store->details(new TeletalWeek(2027, 2), 1, 'Q'));
    }

    public function testTeletalIsAskedByOneRequestAtATime(): void
    {
        $store = new PostgresTeletalStore(self::postgres());
        $other = self::connect();
        $free = static fn (): array => self::column($other, 'SELECT pg_try_advisory_xact_lock(7383538)');

        self::assertSame([false], $store->oneAtATime($free));
        self::assertSame([true], $free());
        try {
            $store->oneAtATime(static fn () => throw new RuntimeException('broken'));
        } catch (RuntimeException $exception) {
            self::assertSame('broken', $exception->getMessage());
        }
        self::assertSame([true], $free(), 'one that breaks holds up no other');
    }

    public function testAFetchChangesTheMenusItemsEventsAndStatusTogether(): void
    {
        $pdo = self::postgres();
        $items = new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $sources = new PostgresSources($pdo);
        $store = new PostgresTeletalStore($pdo);
        $container = TestContainer::create([
            PDO::class => $pdo,
            Items::class => $items,
            ListedItems::class => $items,
            Sources::class => $sources,
            ListedSources::class => $sources,
            TeletalStore::class => $store,
        ]);
        $teletal = $container->get(InMemoryTeletal::class);
        $clock = $container->get(ClockInterface::class);
        $source = $sources->find(Teletal::SOURCE_ID);
        self::assertNotNull($source);
        self::assertSame([false, false, 86400], [$source->enabled, $source->announcing, $source->interval->seconds()]);

        // asked for from the admin app: made by the worker, though the source is off
        $sources->save($source->askedToFetch());
        $teletal->published = ['2026-W52' => self::menu(2026, 52, 'Bean soup')];
        $fetches = new Fetches($container->get(Pipelines::class), $clock, new NullLogger());
        $fetches->due(null, worker: $pdo);
        self::assertEquals([$teletal->published['2026-W52']], $store->menus());
        self::assertSame(['2026-W52'], self::column($pdo, 'SELECT source_item_id FROM items'));
        self::assertSame([], self::column($pdo, 'SELECT * FROM outbox'), 'the first fetch announces nothing');

        // the owner switches it on, on a page loaded before the fetch: it still announces from now on
        $sources->save($source->askedToFetch());
        $teletal->published['2026-W53'] = self::menu(2026, 53, 'Corn soup');
        $fetches->due(null, worker: $pdo);
        self::assertCount(2, $store->menus());
        self::assertCount(1, self::column($pdo, 'SELECT * FROM outbox'));

        // outside the worker's transaction nothing changes
        $teletal->published['2027-W01'] = self::menu(2027, 1, 'Leek soup');
        self::assertNotInstanceOf(
            Fetched::class,
            $container->get(Pipelines::class)->run(FetchSource::class, new ById(Teletal::SOURCE_ID)),
        );
        self::assertCount(2, self::column($pdo, 'SELECT week FROM teletal_menus'));
    }

    private static function menu(int $year, int $week, string $dish): TeletalMenu
    {
        return new TeletalMenu(new TeletalWeek($year, $week), "\"$dish\"", [
            new TeletalDish(1, 'A1', $dish, true, 900, 'Levesek', 'Levesek', TeletalDishType::Soup),
            new TeletalDish(6, 'Q', 'Menü 2', false, 2100, 'Menük', 'Menü 2', null),
        ]);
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

    private static function connect(): PDO
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }

        return Connection::fromUrl($url);
    }

    private static function postgres(): PDO
    {
        self::$pdo = self::connect();
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS teletal_test CASCADE; CREATE SCHEMA teletal_test; SET search_path TO teletal_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
