<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Domain\Items;
use App\Domain\Manga;
use App\Domain\MangaRelease;
use App\Domain\MangaSeries;
use App\Domain\MangaStore;
use App\Domain\Sources;
use App\Infrastructure\InMemory\InMemoryMangaStore;
use App\Infrastructure\InMemory\InMemoryMangaUpdates;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresItems;
use App\Infrastructure\Postgres\PostgresMangaStore;
use App\Infrastructure\Postgres\PostgresSources;
use App\Presentation\Cli\Worker\Fetches;
use App\Tests\TestContainer;
use Closure;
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
 * A contract test: the manga being read, in memory and in PostgreSQL (when `TEST_DATABASE_URL` is set, in a schema of
 * its own). In PostgreSQL also the whole fetch, as the worker makes it.
 */
final class MangaStoreTest extends TestCase
{
    private static ?PDO $pdo = null;

    protected function tearDown(): void
    {
        self::$pdo?->exec('DROP SCHEMA IF EXISTS manga_test CASCADE');
        self::$pdo = null;
    }

    /** @return iterable<string, array{Closure(): MangaStore}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): MangaStore => new InMemoryMangaStore()];
        yield 'PostgreSQL' => [static fn (): MangaStore => new PostgresMangaStore(self::postgres())];
    }

    /** @param Closure(): MangaStore $adapter */
    #[DataProvider('stores')]
    public function testWhatWasFoundOutStaysWhileAMangaIsBeingRead(Closure $adapter): void
    {
        $store = $adapter();
        self::assertSame([], $store->all());

        $store->follow([self::manga(2, 5), self::manga(1, 40)]);
        self::assertEquals([self::manga(1, 40), self::manga(2, 5)], $store->all());

        $store->keep([self::found(1, 40), self::unsure(2, 5), self::found(3, 1)]);
        self::assertEquals([self::found(1, 40), self::unsure(2, 5)], $store->all());

        $store->follow([self::manga(1, 41)]);
        self::assertEquals([self::found(1, 41)], $store->all());

        $store->follow([]);
        self::assertSame([], $store->all());
        $store->follow([self::manga(1, 41)]);
        self::assertEquals([self::manga(1, 41)], $store->all(), 'nothing is known of one that was away');
    }

    public function testAFetchTellsOfAChapterOnceAndKeepsIt(): void
    {
        $pdo = self::postgres();
        $items = new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $sources = new PostgresSources($pdo);
        $store = new PostgresMangaStore($pdo);
        $container = TestContainer::create([
            PDO::class => $pdo,
            Items::class => $items,
            ListedItems::class => $items,
            Sources::class => $sources,
            ListedSources::class => $sources,
            MangaStore::class => $store,
        ]);
        $mangaUpdates = $container->get(InMemoryMangaUpdates::class);
        $fetches = new Fetches(
            $container->get(Pipelines::class),
            $container->get(ClockInterface::class),
            new NullLogger(),
        );
        $source = $sources->find(MangaStore::SOURCE_ID);
        self::assertNotNull($source);
        self::assertSame([false, false, 3600], [$source->enabled, $source->announcing, $source->interval->seconds()]);

        $store->follow([self::manga(1, 40)]);
        $mangaUpdates->series = [self::series()];
        foreach (['50', '51', '51b'] as $i => $chapter) {
            $mangaUpdates->releases[101][] = new MangaRelease(
                $i,
                $chapter,
                ['Example Scans'],
                new DateTimeImmutable("2026-12-2{$i}T10:00:00Z"),
            );
            $now = $sources->find(MangaStore::SOURCE_ID);
            self::assertNotNull($now);
            $sources->save($now->askedToFetch());
            $fetches->due(null, worker: $pdo);
        }

        self::assertSame(['1:51'], self::column($pdo, 'SELECT source_item_id FROM items'));
        self::assertCount(1, self::column($pdo, 'SELECT * FROM outbox'));
        self::assertSame('51', $store->all()[0]->latest?->chapter);
        self::assertFalse($sources->find(MangaStore::SOURCE_ID)?->fetchAsked);
    }

    private static function manga(int $id, int $read): Manga
    {
        return new Manga($id, 'Tetsu no Niwa', 'Iron Garden', ['Tetsu no Niwa', 'Iron Garden'], 'manhwa', 2022, $read);
    }

    private static function found(int $id, int $read): Manga
    {
        return new Manga(
            $id,
            'Tetsu no Niwa',
            'Iron Garden',
            ['Tetsu no Niwa', 'Iron Garden'],
            'manhwa',
            2022,
            $read,
            self::series(),
            [],
            new DateTimeImmutable('2026-12-20T10:00:00.5Z'),
            new MangaRelease(9, '53b', ['Example Scans'], new DateTimeImmutable('2026-12-22T15:27:22-08:00')),
        );
    }

    private static function unsure(int $id, int $read): Manga
    {
        return new Manga(
            $id,
            'Tetsu no Niwa',
            'Iron Garden',
            ['Tetsu no Niwa', 'Iron Garden'],
            'manhwa',
            2022,
            $read,
            null,
            [self::series(), new MangaSeries(102, 'Iron', 'Iron!', 'Manga', null, 'https://www.mangaupdates.com/b')],
            new DateTimeImmutable('2026-12-20T10:00:00.5Z'),
        );
    }

    private static function series(): MangaSeries
    {
        return new MangaSeries(101, 'Iron Garden', 'Iron Garden', 'Manhwa', 2022, 'https://www.mangaupdates.com/a');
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
            'DROP SCHEMA IF EXISTS manga_test CASCADE; CREATE SCHEMA manga_test; SET search_path TO manga_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
