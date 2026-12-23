<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Domain\AnimeStore;
use App\Domain\CinemaSchedule;
use App\Domain\Export;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\FetchProblem;
use App\Domain\IncomingExport;
use App\Domain\IncomingExports;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Item;
use App\Domain\ItemLink;
use App\Domain\Items;
use App\Domain\KeepCount;
use App\Domain\MangaStore;
use App\Domain\Problem;
use App\Domain\SavedFile;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceName;
use App\Domain\Sources;
use App\Domain\Takeouts;
use App\Domain\Teletal;
use App\Domain\WaitedMovies;
use App\Domain\YouTube;
use App\Infrastructure\Goodreads\HttpGoodreads;
use App\Infrastructure\Goodreads\Library;
use App\Infrastructure\Imdb\TitleBasics;
use App\Infrastructure\InMemory\InMemoryExports;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemorySources;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresAnnouncements;
use App\Infrastructure\Postgres\PostgresDiscovery;
use App\Infrastructure\Postgres\PostgresExports;
use App\Infrastructure\Postgres\PostgresItems;
use App\Infrastructure\Postgres\PostgresNotices;
use App\Infrastructure\Postgres\PostgresSources;
use App\Infrastructure\Tmdb\PostgresTmdb;
use App\Infrastructure\Tmdb\TmdbClient;
use App\Infrastructure\YouTube\Subscriptions;
use App\Presentation\Cli\Worker\Fetches;
use App\Tests\Support\TestClock;
use App\Tests\TestContainer;
use Closure;
use LogicException;
use PDO;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

use function Safe\gzencode;
use function Safe\json_decode;
use function Safe\json_encode;

/**
 * A contract test: the same cases for the in-memory sources and items the application tests use and
 * the PostgreSQL ones the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make
 * test` sets it to the service's own database): each case in a schema of its own, dropped after it.
 */
final class StoresTest extends TestCase
{
    /** the coded source the migration adds */
    private const string IMDB = '01a28000-0000-7000-8000-000000000001';
    private const string MYANIMELIST = '01a28000-0000-7000-8000-000000000002';
    private const string STEAM = '01a28000-0000-7000-8000-000000000003';
    private const string GOODREADS = '01a28000-0000-7000-8000-000000000007';
    private const string TMDB = '01a28000-0000-7000-8000-000000000006';
    private const string DISCOVERY = '01a28000-0000-7000-8000-000000000005';
    private const string NCORE = '01a28000-0000-7000-8000-000000000004';

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{Sources&ListedSources, Items&ListedItems}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $items = new InMemoryItems();
            $sources = new InMemorySources($items);
            // as the migration adds it
            $sources->addCoded(new DateTimeImmutable('2026-12-16T00:00:00Z'));

            return [$sources, $items];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::postgres();

            return [new PostgresSources($pdo), new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'))];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{Sources&ListedSources, Items&ListedItems} $adapters */
    #[DataProvider('adapters')]
    public function testASourceIsKeptFoundAndSaved(Closure $adapters): void
    {
        [$sources] = $adapters();
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00.001Z');

        self::assertEquals($telex, $sources->find($telex->id));
        self::assertEquals($telex, $sources->named(self::sourceName('telex')));
        self::assertNull($sources->named(self::sourceName('hvg')));
        self::assertNull($sources->find('01a27107-0000-7000-8000-000000000000'));
        self::assertNull($sources->find('not an id'));
        self::assertTrue($telex->enabled);
        self::assertFalse($telex->announcing);

        $problem = new Problem(new DateTimeImmutable('2026-12-16T09:00:00.123Z'), 'Gone (HTTP 404)', 'Change it.');
        $changed = $telex
            ->askedToFetch()
            ->remembering(['ratingsTotal' => 1452, 'watchlistModifiedAt' => '2026-12-01T10:00:00Z'])
            ->withSettings(
                false,
                self::interval(3600),
                self::keep(50),
                self::url('https://telex.hu/new'),
                ItemLink::Guid,
            )
            ->fetched(new DateTimeImmutable('2026-12-16T08:30:00.5Z'))
            ->failed($problem)
            ->noticeSent(new DateTimeImmutable('2026-12-16T09:00:01Z'));
        $sources->save($changed);

        self::assertEquals($changed, $sources->find($telex->id));
        self::assertSame(
            ['ratingsTotal' => 1452, 'watchlistModifiedAt' => '2026-12-01T10:00:00Z'],
            $sources->find($telex->id)?->state,
        );
        self::assertSame(
            [$telex->id, self::IMDB, self::MYANIMELIST, self::STEAM, self::NCORE, self::DISCOVERY, self::TMDB,
                self::GOODREADS, YouTube::SOURCE_ID, Takeouts::SOURCE_ID, CinemaSchedule::SOURCE_ID,
                AnimeStore::SOURCE_ID, WaitedMovies::SOURCE_ID, Teletal::SOURCE_ID, MangaStore::SOURCE_ID],
            array_map(static fn (Source $s): string => $s->id, $sources->all()),
        );
        $imdb = $sources->named(self::sourceName('imdb'));
        self::assertNotNull($imdb);
        self::assertSame(SourceKind::Imdb, $imdb->kind);
        self::assertFalse($imdb->enabled);
        self::assertSame(86400, $imdb->interval->seconds());
        self::assertSame(30, $imdb->keep->count());
        self::assertNull($imdb->feedUrl);
        $ncore = $sources->named(self::sourceName('ncore'));
        self::assertNotNull($ncore);
        self::assertSame(SourceKind::NCore, $ncore->kind);
        self::assertFalse($ncore->enabled);
        self::assertSame(900, $ncore->interval->seconds());
        self::assertSame(1000, $ncore->keep->count());
        self::assertNull($ncore->feedUrl);
    }

    /** @param Closure(): array{Sources&ListedSources, Items&ListedItems} $adapters */
    #[DataProvider('adapters')]
    public function testSourcesAreListedOldestFirstWithTheirItems(Closure $adapters): void
    {
        [$sources, $items] = $adapters();
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00.001Z');
        $hvg = self::feed($sources, 'hvg', '2026-12-16T08:00:00.002Z');
        $items->keepNew($telex, self::incoming('B', 'A'), new DateTimeImmutable('2026-12-16T09:00:00Z'));

        $page = $sources->page(1, null);
        self::assertSame(['telex'], array_map(static fn ($s) => $s->source->name->asString(), $page->sources));
        self::assertSame(2, $page->sources[0]->itemCount);
        self::assertEquals(new DateTimeImmutable('2026-12-16T09:00:00.001Z'), $page->sources[0]->newestItemAt);
        self::assertTrue($page->hasNextPage);
        self::assertSame(16, $page->totalCount);

        $rest = $sources->page(15, $telex->id);
        self::assertSame(
            [$hvg->id, self::IMDB, self::MYANIMELIST, self::STEAM, self::NCORE, self::DISCOVERY, self::TMDB,
                self::GOODREADS, YouTube::SOURCE_ID, Takeouts::SOURCE_ID, CinemaSchedule::SOURCE_ID,
                AnimeStore::SOURCE_ID, WaitedMovies::SOURCE_ID, Teletal::SOURCE_ID, MangaStore::SOURCE_ID],
            array_map(static fn ($s) => $s->source->id, $rest->sources),
        );
        self::assertSame(0, $rest->sources[0]->itemCount);
        self::assertNull($rest->sources[0]->newestItemAt);
        self::assertFalse($rest->hasNextPage);

        self::assertSame(2, $sources->source($telex->id)?->itemCount);
        self::assertNull($sources->source('01a27107-0000-7000-8000-000000000000'));
    }

    /** @param Closure(): array{Sources&ListedSources, Items&ListedItems} $adapters */
    #[DataProvider('adapters')]
    public function testOnlyItemsNotSeenBeforeAreKeptTheOldestFirst(Closure $adapters): void
    {
        [$sources, $items] = $adapters();
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00Z');
        $at = new DateTimeImmutable('2026-12-16T09:00:00Z');

        $first = $items->keepNew($telex, self::incoming('B', 'A'), $at);
        $second = $items->keepNew($telex, self::incoming('C', 'B', 'A'), $at->modify('+1 minute'));

        self::assertSame(['A', 'B'], self::titles($first));
        self::assertSame(['C'], self::titles($second));
        self::assertEquals($at->modify('+1 millisecond'), $first[1]->firstSeenAt);
        self::assertSame(['C', 'B', 'A'], self::titles($items->page(10, null, 'telex', null)->items));
        $kept = $items->item($first[0]->id);
        self::assertNotNull($kept);
        self::assertEquals($first[0], $kept);
        self::assertSame('https://news.example/A', $kept->url);
        self::assertEquals(new DateTimeImmutable('2026-12-15T10:00:00Z'), $kept->publishedAt);
        self::assertSame(['author' => ['Kiss Anna'], 'category' => ['Belföld', 'Sport']], $kept->fields);
    }

    /** @param Closure(): array{Sources&ListedSources, Items&ListedItems} $adapters */
    #[DataProvider('adapters')]
    public function testItemsAreListedNewestFirstBySourceAndTime(Closure $adapters): void
    {
        [$sources, $items] = $adapters();
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00Z');
        $hvg = self::feed($sources, 'hvg', '2026-12-16T08:00:01Z');
        $items->keepNew($telex, self::incoming('T2', 'T1'), new DateTimeImmutable('2026-12-16T09:00:00Z'));
        $items->keepNew($hvg, self::incoming('H1'), new DateTimeImmutable('2026-12-16T10:00:00Z'));

        $all = $items->page(2, null, null, null);
        self::assertSame(['H1', 'T2'], self::titles($all->items));
        self::assertTrue($all->hasNextPage);
        self::assertSame(3, $all->totalCount);
        self::assertSame(['T1'], self::titles($items->page(2, $all->items[1]->id, null, null)->items));

        self::assertSame(['T2', 'T1'], self::titles($items->page(10, null, 'telex', null)->items));
        self::assertSame(2, $items->page(10, null, 'telex', null)->totalCount);
        self::assertSame([], $items->page(10, null, 'nothing', null)->items);
        $since = $items->page(10, null, null, new DateTimeImmutable('2026-12-16T09:00:00.001Z'));
        self::assertSame(['H1', 'T2'], self::titles($since->items));
        self::assertSame(2, $since->totalCount);
        self::assertNull($items->item('01a27107-0000-7000-8000-000000000000'));
        self::assertNull($items->item('not an id'));
    }

    /** @param Closure(): array{Sources&ListedSources, Items&ListedItems} $adapters */
    #[DataProvider('adapters')]
    public function testOnlyTheNewestUpToTheKeepCountStayAndThoseStillListed(Closure $adapters): void
    {
        [$sources, $items] = $adapters();
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00Z')
            ->withSettings(true, self::interval(1800), self::keep(2), null, ItemLink::Link);
        $sources->save($telex);
        $at = new DateTimeImmutable('2026-12-16T09:00:00Z');

        $items->keepNew($telex, self::incoming('C', 'B', 'A'), $at);
        self::assertSame(['C', 'B', 'A'], self::titles($items->page(10, null, 'telex', null)->items));

        $items->keepNew($telex, self::incoming('D', 'C'), $at->modify('+1 minute'));
        self::assertSame(['D', 'C'], self::titles($items->page(10, null, 'telex', null)->items));
    }

    /** @param Closure(): array{Sources&ListedSources, Items&ListedItems} $adapters */
    #[DataProvider('adapters')]
    public function testASourceDeletedTakesItsItems(Closure $adapters): void
    {
        [$sources, $items] = $adapters();
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00Z');
        $hvg = self::feed($sources, 'hvg', '2026-12-16T08:00:01Z');
        $items->keepNew($telex, self::incoming('T'), new DateTimeImmutable('2026-12-16T09:00:00Z'));
        $items->keepNew($hvg, self::incoming('H'), new DateTimeImmutable('2026-12-16T09:00:00Z'));

        $sources->delete($telex);

        self::assertNull($sources->find($telex->id));
        self::assertSame(['H'], self::titles($items->page(10, null, null, null)->items));
    }

    /** @param Closure(): array{Sources&ListedSources, Items&ListedItems} $adapters */
    #[DataProvider('adapters')]
    public function testExportsAreRecordedNewestFirstAndOnlyTheNewestKept(Closure $adapters): void
    {
        [$sources] = $adapters();
        $exports = $sources instanceof InMemorySources ? new InMemoryExports() : self::postgresExports();
        $imdb = $sources->named(self::sourceName('imdb'));
        self::assertNotNull($imdb);
        $keepTwo = $imdb->withSettings(false, self::interval(86400), self::keep(2), null, ItemLink::Link);
        $sources->save($keepTwo);
        $at = new DateTimeImmutable('2026-12-16T09:00:00Z');

        foreach (['ratings', 'watchlist', 'ratings'] as $i => $name) {
            $exports->keep(
                $keepTwo,
                new IncomingExport($name, "Const\ntt1\n", 1),
                new SavedFile("file-$i", "sync/imdb/exports/$i-$name.csv"),
                $at->modify("+$i minutes"),
            );
        }

        $page = $exports->page(10, null, 'imdb');
        self::assertSame(
            ['ratings', 'watchlist'],
            array_map(static fn (Export $e): string => $e->name, $page->exports),
        );
        self::assertSame(2, $page->totalCount);
        self::assertSame('sync/imdb/exports/2-ratings.csv', $page->exports[0]->file->path);
        self::assertSame('file-2', $page->exports[0]->file->id);
        self::assertSame(1, $page->exports[0]->rows);
        self::assertEquals($at->modify('+2 minutes'), $page->exports[0]->receivedAt);
        self::assertSame([], $exports->page(10, null, 'telex')->exports);
        $rest = $exports->page(1, $page->exports[0]->id, null);
        self::assertSame(['watchlist'], array_map(static fn (Export $e): string => $e->name, $rest->exports));
    }

    public function testAnExportIsAnnouncedOnlyWhenTheSourceIsAnnouncing(): void
    {
        $pdo = self::postgres();
        $sources = new PostgresSources($pdo);
        $exports = new PostgresExports($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $imdb = $sources->named(self::sourceName('imdb'));
        self::assertNotNull($imdb);
        $at = new DateTimeImmutable('2026-12-16T09:00:00Z');
        $file = new SavedFile('file-1', 'sync/imdb/exports/a-ratings.csv');

        $exports->keep($imdb, new IncomingExport('ratings', "Const\n", 0), $file, $at);
        self::assertSame([], self::outbox($pdo));

        $kept = $exports->keep($imdb->fetched($at), new IncomingExport('watchlist', "Const\n", 0), $file, $at);
        $events = self::outbox($pdo);
        self::assertSame(['sync.export.received'], array_column($events, 'type'));
        self::assertSame([
            'id' => $kept->id,
            'source' => 'imdb',
            'export' => 'watchlist',
            'fileId' => 'file-1',
            'path' => 'sync/imdb/exports/a-ratings.csv',
            'rows' => 0,
            'receivedAt' => '2026-12-16T09:00:00.000Z',
        ], $events[0]['data']);
    }

    public function testTheOwnerIsToldThroughTheNotifier(): void
    {
        $pdo = self::postgres();
        $sources = new PostgresSources($pdo);
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00Z');
        $problem = new Problem(new DateTimeImmutable('2026-12-17T09:00:00Z'), 'Gone (HTTP 404)', 'Change the URL.');

        $notices = new PostgresNotices($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $notices->tell($telex->failed($problem), $problem);

        $events = self::outbox($pdo);
        self::assertSame(['sync.notification.requested'], array_column($events, 'type'));
        self::assertSame([
            'dedupeKey' => "source-failing:$telex->id:2026-12-17T09:00:00",
            'title' => 'telex is not fetched',
            'text' => 'Gone (HTTP 404). Change the URL.',
            'link' => "/sources?source=$telex->id",
            'urgency' => 'normal',
        ], $events[0]['data']);
    }

    public function testAFailingStreaksStartAndEndAreAnnounced(): void
    {
        $pdo = self::postgres();
        $telex = self::feed(new PostgresSources($pdo), 'telex', '2026-12-16T08:00:00Z');
        $announcements = new PostgresAnnouncements($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));

        $announcements->failed($telex, new Problem(
            new DateTimeImmutable('2026-12-17T09:00:00Z'),
            'Gone (HTTP 404)',
            'Change the URL.',
        ));
        // the outbox orders by the millisecond: in the same one the two would come in any order
        usleep(2000);
        $pdo->beginTransaction();
        $announcements->recovered($telex);
        self::assertTrue($pdo->inTransaction(), 'the transaction open goes on');
        $pdo->commit();

        $events = self::outbox($pdo);
        self::assertSame(['sync.source.failed', 'sync.source.recovered'], array_column($events, 'type'));
        self::assertSame([$telex->id, $telex->id], array_column($events, 'subject'));
        self::assertSame([
            ['id' => $telex->id, 'source' => 'telex', 'problem' => 'Gone (HTTP 404)', 'ownerMustAct' => false],
            ['id' => $telex->id, 'source' => 'telex'],
        ], array_column($events, 'data'));
    }

    public function testNewItemsAreAnnouncedOnlyWhenTheSourceIsAnnouncing(): void
    {
        $pdo = self::postgres();
        $sources = new PostgresSources($pdo);
        $items = new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00Z');
        $at = new DateTimeImmutable('2026-12-16T09:00:00Z');

        $items->keepNew($telex, self::incoming('A'), $at);
        self::assertSame([], self::outbox($pdo));

        $items->keepNew($telex->fetched($at), self::incoming('B', 'A'), $at->modify('+1 minute'));
        $events = self::outbox($pdo);
        self::assertSame(['sync.item.received'], array_column($events, 'type'));
        $data = $events[0]['data'] ?? null;
        self::assertIsArray($data);
        self::assertSame('telex', $data['source'] ?? null);
        self::assertSame('B', $data['title'] ?? null);
        self::assertSame('B', $data['sourceItemId'] ?? null);
        self::assertSame('2026-12-15T10:00:00.000Z', $data['publishedAt'] ?? null);
        self::assertSame(['author' => ['Kiss Anna'], 'category' => ['Belföld', 'Sport']], $data['fields'] ?? null);
    }

    public function testItemsKeptInsideAnOpenTransactionJoinIt(): void
    {
        $pdo = self::postgres();
        $sources = new PostgresSources($pdo);
        $items = new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $telex = self::feed($sources, 'telex', '2026-12-16T08:00:00Z');
        $pdo->beginTransaction();
        $items->keepNew($telex, self::incoming('A'), new DateTimeImmutable('2026-12-16T09:00:00Z'));
        self::assertTrue($pdo->inTransaction(), 'the open transaction is still open');
        $pdo->rollBack();

        self::assertSame(
            0,
            $items->page(10, null, null, null)->totalCount,
            'rolled back with the transaction it joined',
        );
    }

    private static function feed(Sources $sources, string $name, string $at): Source
    {
        return $sources->addFeed(
            self::sourceName($name),
            self::url("https://$name.example/rss"),
            ItemLink::Link,
            self::interval(1800),
            self::keep(200),
            new DateTimeImmutable($at),
        );
    }

    /** The items as a feed lists them, newest first: each title its own id. */
    private static function incoming(string ...$titles): IncomingItems
    {
        return new IncomingItems(array_values(array_map(static fn (string $title): IncomingItem => new IncomingItem(
            $title !== '' ? $title : throw new LogicException('a title'),
            $title,
            "https://news.example/$title",
            new DateTimeImmutable('2026-12-15T10:00:00Z'),
            ['author' => ['Kiss Anna'], 'category' => ['Belföld', 'Sport']],
        ), $titles)));
    }

    /**
     * @param list<Item> $items
     * @return list<string>
     */
    private static function titles(array $items): array
    {
        return array_map(static fn (Item $item): string => $item->title, $items);
    }

    /**
     * @return list<array{type: mixed, subject: mixed, data: mixed}> the events in the outbox, oldest first
     * @phpstan-impure the outbox changes between calls
     */
    private static function outbox(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT event FROM outbox ORDER BY recorded_at, id');
        $events = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_COLUMN) as $event) {
            $decoded = json_decode(is_string($event) ? $event : '', true);
            $events[] = [
                'type' => is_array($decoded) ? ($decoded['type'] ?? null) : null,
                'subject' => is_array($decoded) ? ($decoded['subject'] ?? null) : null,
                'data' => is_array($decoded) ? ($decoded['data'] ?? null) : null,
            ];
        }

        return $events;
    }

    private static function sourceName(string $name): SourceName
    {
        $sourceName = SourceName::from($name);

        return $sourceName instanceof SourceName ? $sourceName : throw new LogicException("$name is no name");
    }

    private static function url(string $url): FeedUrl
    {
        $feedUrl = FeedUrl::from($url);

        return $feedUrl instanceof FeedUrl ? $feedUrl : throw new LogicException("$url is no URL");
    }

    private static function interval(int $seconds): FetchInterval
    {
        $interval = FetchInterval::from($seconds);

        return $interval instanceof FetchInterval ? $interval : throw new LogicException("$seconds is no interval");
    }

    private static function keep(int $count): KeepCount
    {
        $keep = KeepCount::from($count);

        return $keep instanceof KeepCount ? $keep : throw new LogicException("$count is no keep count");
    }

    private static function postgresExports(): PostgresExports
    {
        $pdo = self::$pdo ?? throw new LogicException('no PostgreSQL');

        return new PostgresExports($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
    }

    public function testAnAbnormalDeltaDoesNotPoisonTheNextComparison(): void
    {
        $pdo = self::postgres();
        $source = new PostgresSources($pdo)->named(self::sourceName('imdbdiscovery'));
        self::assertNotNull($source);
        $header = "tconst\ttitleType\tprimaryTitle\toriginalTitle\tisAdult\tstartYear"
            . "\tendYear\truntimeMinutes\tgenres\n";
        $row = static fn (int $id): string => "tt$id\tmovie\tMoon\tMoon\t0\t2026\t\\N\t90\tSci-Fi\n";
        $base = implode('', array_map($row, range(1, 10)));
        $flood = implode('', array_map($row, range(11, 2011)));
        $valid = gzencode($header . $base);
        $corrupt = substr_replace($valid, ~$valid[-8], -8, 1);
        $http = new MockHttpClient(array_map(static fn (string $body) => new MockResponse($body), [
            $valid, $corrupt, gzencode($header), gzencode($header . str_replace('tt1', 'bad', $base)),
            gzencode($header . $base . $flood), gzencode($header . substr($base, strlen($row(1))) . $row(11)),
            gzencode($header . $base . $row(11)),
        ]));
        $scanner = new PostgresDiscovery($pdo, new TitleBasics($http), 1);
        foreach ([0, null, null, null, null, 1, 0] as $expected) {
            $pdo->beginTransaction();
            $result = $scanner->scan($source);
            if ($expected === null) {
                self::assertInstanceOf(FetchProblem::class, $result);
            } else {
                self::assertInstanceOf(IncomingItems::class, $result);
                self::assertCount($expected, $result->items);
                $source = $source->fetched(new DateTimeImmutable())->remembering($result->state ?? []);
            }
            $pdo->commit();
        }
    }

    public function testDailyDiscoverySurvivesRollbacksCorrectionsAndPruning(): void
    {
        $pdo = self::postgres();
        $sources = new PostgresSources($pdo);
        $items = new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $source = $sources->named(self::sourceName('imdbdiscovery'));
        self::assertNotNull($source);
        self::assertFalse($source->enabled);
        $header = "tconst\ttitleType\tprimaryTitle\toriginalTitle\tisAdult\tstartYear"
            . "\tendYear\truntimeMinutes\tgenres\n";
        $a = "tt1\tmovie\tOld\tOld\t0\t2001\t\\N\t90\tDrama\n";
        $b = $a . "tt2\tmovie\tMoon\tLuna\t0\t2027\t\\N\t90\tSci-Fi,Drama\n"
            . "tt3\tmovie\tLate\t\\N\t0\t\\N\t\\N\t90\t\\N\n"
            . "tt4\tshort\tShort\tShort\t0\t2027\t\\N\t10\tSci-Fi\n"
            . "tt5\tmovie\tOther\tOther\t1\t2027\t\\N\t90\tSci-Fi\n";
        $c = str_replace(["2027", "90\t\\N", '2001'], ['2028', "90\tSci-Fi", '2002'], $b);
        $http = new MockHttpClient(array_map(static fn (string $body) => new MockResponse($body), [
            gzencode($header . $a), substr(gzencode($header . $b), 0, -3), gzencode("broken\n"),
            gzencode($header . $b), gzencode($header . $b), gzencode($header . $c),
            gzencode($header . str_replace('Moon', 'Moonlight', $c)), gzencode($header . $a),
        ]));
        $scanner = new PostgresDiscovery($pdo, new TitleBasics($http), 1);
        foreach ([0, null, null, 2, 2, 2, 0, null] as $day => $expected) {
            $pdo->beginTransaction();
            $result = $scanner->scan($source);
            if ($expected === null) {
                self::assertInstanceOf(FetchProblem::class, $result);
                $pdo->commit();
                continue;
            }
            self::assertInstanceOf(IncomingItems::class, $result);
            self::assertCount($expected, $result->items);
            $at = new DateTimeImmutable("2026-01-0" . ($day + 1));
            $items->keepNew($source, $result, $at);
            if ($day === 3) {
                $pdo->rollBack();
                continue;
            }
            $source = $source->fetched($at)->remembering($result->state ?? []);
            $sources->save($source);
            $pdo->commit();
        }
        self::assertCount(4, self::outbox($pdo));
        $pdo->exec('DELETE FROM items');
        self::assertNull($items->item('tt1'));
        self::assertSame('Moonlight', $items->item('tt2')?->title);
        self::assertSame('tt2:2', $items->item('tt2')->sourceItemId);
        self::assertSame(['Sci-Fi'], $items->item('tt3')?->fields['genres']);
    }

    public function testRegionalCinemaSnapshotsAreIndependentOfDiscovery(): void
    {
        $pdo = self::postgres();
        $pdo->exec("INSERT INTO discovery_movies (imdb_id, fingerprint, revision)"
            . " VALUES ('tt99', gen_random_uuid(), 0)");
        $clock = new TestClock();
        $provider = new class {
            public string $mode = 'normal';
            public int $requests = 0;
            public int $credentialAsks = 0;
        };
        /** @param array<string,mixed> $options */
        $answer = static function (string $method, string $url, array $options) use ($provider): MockResponse {
            $mode = $provider->mode;
            if (str_contains($url, '/connections/tmdb/credential')) {
                ++$provider->credentialAsks;
                return new MockResponse(json_encode(['kind' => 'fields', 'fields' => ['token' => 'fixture-only']]));
            }
            ++$provider->requests;
            self::assertStringNotContainsString('fixture-only', $url);
            self::assertContains('Authorization: Bearer fixture-only', (array) $options['headers']);
            if ($mode === 'denied') {
                return new MockResponse('fixture-only', ['http_code' => 401]);
            }
            if ($mode === 'limit') {
                return new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 120']]);
            }
            if ($mode === 'timeout') {
                return new MockResponse('', ['error' => 'fixture-only']);
            }
            if (str_contains($url, 'discover/movie')) {
                self::assertStringContainsString('region=US', $url);
                self::assertStringContainsString('release_date.gte=2026-12-14', $url);
                self::assertStringContainsString('release_date.lte=2027-01-12', $url);
                self::assertStringContainsString('with_release_type=3%7C2', $url);
                $page = str_contains($url, 'page=2') ? 2 : 1;
                if ($mode === 'partial' && $page === 2) {
                    return new MockResponse('{}');
                }
                $count = $mode === 'cancel' ? 0 : 2;
                return new MockResponse(json_encode([
                    'page' => $page, 'total_pages' => $count,
                    'total_results' => $count + ($mode === 'short' ? 1 : 0),
                    'results' => $count === 0 ? [] : [['id' => $page]],
                ]));
            }
            self::assertStringContainsString('append_to_response=release_dates%2Cexternal_ids', $url);
            $id = str_contains($url, '/movie/1?') ? 1 : 2;
            $regular = $mode === 'move' ? '2027-01-03' : '2026-12-18';
            return new MockResponse(json_encode([
                'id' => $id, 'title' => 'Moon', 'original_title' => 'Moon', 'release_date' => '2025-01-01',
                'genres' => [['name' => 'Drama']],
                'external_ids' => ['imdb_id' => $id === 1 ? 'tt99' : ($mode === 'move' ? 'tt88' : null)],
                'release_dates' => ['results' => [
                    ['iso_3166_1' => 'US', 'release_dates' => [
                        ['type' => 1, 'release_date' => '2026-12-15'],
                        ['type' => 2, 'release_date' => '2026-12-16'],
                        ['type' => $id === 1 ? 3 : 4, 'release_date' => $regular . 'T23:30:00Z'],
                    ]],
                    ['iso_3166_1' => 'HU', 'release_dates' => [
                        ['type' => 3, 'release_date' => '2027-01-02'],
                    ]],
                ]],
            ]));
        };
        $http = new MockHttpClient($answer);
        $client = new TmdbClient($http, new Connections($http, 'service-token', $clock, 'http://connections:8080'));
        $tmdb = new PostgresTmdb($pdo, $client, $clock);
        self::assertNull(self::refreshCalendar($pdo, $tmdb));
        self::assertSame(4, $provider->requests);
        self::assertNull(self::refreshCalendar($pdo, $tmdb));
        $films = $tmdb->calendar('US')->films;
        self::assertSame(['2026-12-16', '2026-12-18'], array_column($films, 'day'));
        self::assertSame([true, false], array_column($films, 'limited'));
        self::assertSame([null, 'tt99'], array_column($films, 'imdbId'));
        self::assertSame([], self::outbox($pdo));
        self::assertNull(new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'))->item('tt99'));

        $provider->mode = 'short';
        self::assertNull(self::refreshCalendar($pdo, $tmdb));
        self::assertSame($films, $tmdb->calendar('US')->films);

        $provider->mode = 'partial';
        self::assertNotNull(self::refreshCalendar($pdo, $tmdb));
        self::assertSame($films, $tmdb->calendar('US')->films);
        self::assertTrue($tmdb->calendar('US')->stale);
        foreach (['denied', 'timeout', 'limit'] as $mode) {
            $provider->mode = $mode;
            $asks = $provider->credentialAsks;
            $failure = self::refreshCalendar($pdo, $tmdb);
            if ($mode === 'timeout') {
                // the token refused just before is asked for again, not kept for 5 minutes
                self::assertSame($asks + 1, $provider->credentialAsks);
            }
            self::assertNotNull($failure);
            self::assertStringNotContainsString('fixture-only', $failure->message . $failure->whatToDo);
            self::assertSame($films, $tmdb->calendar('US')->films);
        }
        $before = $provider->requests;
        self::assertNotNull(self::refreshCalendar($pdo, $tmdb));
        self::assertSame($before, $provider->requests);
        $pdo->exec('UPDATE cinema_calendars SET retry_at = null');
        $provider->mode = 'move';
        self::assertNull(self::refreshCalendar($pdo, $tmdb));
        self::assertFalse($tmdb->calendar('US')->stale);
        self::assertSame(['tt88', 'tt99'], array_column($tmdb->calendar('US')->films, 'imdbId'));
        self::assertSame('2027-01-03', $tmdb->calendar('US')->films[1]['day']);
        $provider->mode = 'cancel';
        self::assertNull(self::refreshCalendar($pdo, $tmdb));
        self::assertSame([], $tmdb->calendar('US')->films);
    }

    /** @phpstan-impure */
    private static function refreshCalendar(PDO $pdo, PostgresTmdb $tmdb): ?FetchProblem
    {
        $pdo->beginTransaction();
        $error = $tmdb->refresh();
        $pdo->commit();
        return $error;
    }

    public function testGoodreadsOverlappingRequestAndExportCommit(): void
    {
        $pdo = self::postgres();
        $sources = new PostgresSources($pdo);
        $source = $sources->find(self::GOODREADS);
        self::assertNotNull($source);
        $sources->save($source->askedToFetch());
        self::assertTrue($sources->find(self::GOODREADS)?->fetchAsked);
        $at = new DateTimeImmutable('2026-12-31T22:59:59Z');
        $done = $source->fetched($at)->remembering(['digest' => 'previous']);
        $pdo->beginTransaction();
        $sources->save($done);
        $pdo->commit();
        $sources->save($source->askedToFetch());
        self::assertFalse($sources->find(self::GOODREADS)?->fetchAsked);
        $exports = self::postgresExports();
        $file = new SavedFile('id', 'sync/goodreads/exports/test.csv');
        $pdo->beginTransaction();
        $exports->keep($done, new IncomingExport('library', 'csv', 2, false), $file, $at);
        self::assertSame([], self::outbox($pdo));
        $exports->keep($done, new IncomingExport('library', 'csv', 2), $file, $at);
        $sources->save($done->remembering(['digest' => 'next']));
        self::assertCount(1, self::outbox($pdo));
        $pdo->rollBack();
        self::assertSame([], self::outbox($pdo));
        self::assertSame(['digest' => 'previous'], $sources->find(self::GOODREADS)?->state);
    }

    public function testGoodreadsRecoveryAndMonthBoundary(): void
    {
        $pdo = self::postgres();
        $source = (new PostgresSources($pdo))->find(self::GOODREADS);
        self::assertNotNull($source);
        $clock = new TestClock();
        self::assertFalse($source->isDueAt($clock->now()));
        $source = $source->withSettings(true, $source->interval, $source->keep, null, $source->itemLink);
        self::assertTrue($source->isDueAt($clock->now()));
        $page = static fn () => new MockResponse(
            '<meta name="csrf-token" content="test"><button id="export" data-userid="12">Export</button>',
            ['response_headers' => ['Content-Type: text/html']],
        );
        $pending = static fn () => new MockResponse('', ['http_code' => 404]);
        $csv = static fn (string $body) => new MockResponse($body, ['response_headers' => ['Content-Type: text/csv']]);
        $body = "Book Id,Title,Author,My Rating,Exclusive Shelf,Date Read,Read Count,Date Added\n1,A,B,4,read,,1,\n";
        $post = static fn () => new MockResponse('ok', ['response_headers' => ['Content-Type: text/plain']]);
        $mock = new MockHttpClient([
            $page(), $post(), $pending(), $pending(), new MockResponse('', ['http_code' => 500]),
            $page(), $csv(''), $csv($body),
            $page(), $post(), $pending(), $csv(''), $csv($body),
            $page(), $post(), $pending(), $csv(''), $csv(str_replace(',4,', ',5,', $body)),
        ]);
        $credentials = new MockHttpClient(static fn () => new MockResponse(
            '{"kind":"fields","fields":{"cookie":"a=test"}}',
        ));
        $library = new Library(new HttpGoodreads(
            $mock,
            new Connections($credentials, 'token', $clock, 'http://connections:8080'),
            static function (): void {
            },
        ), static fn () => $pdo, $clock);
        self::assertInstanceOf(FetchProblem::class, $library->library($source));
        self::assertSame([], $source->state);
        $first = $library->library($source);
        self::assertInstanceOf(IncomingExports::class, $first);
        self::assertSame(8, $mock->getRequestsCount());
        $source = $source->fetched(new DateTimeImmutable('2026-12-31T22:59:59Z'))->remembering($first->state);
        self::assertFalse($source->isDueAt(new DateTimeImmutable('2026-12-31T22:59:59Z')));
        self::assertTrue($source->isDueAt(new DateTimeImmutable('2026-12-31T23:00:00Z')));
        self::assertTrue($source->askedToFetch()->isDueAt($clock->now()));
        $same = $library->library($source);
        self::assertInstanceOf(IncomingExports::class, $same);
        self::assertFalse($same->exports[0]->changed);
        $changed = $library->library($source->remembering($same->state));
        self::assertInstanceOf(IncomingExports::class, $changed);
        self::assertTrue($changed->exports[0]->changed);
    }

    public function testYouTubeThroughConnectionsWorkerAndAdmin(): void
    {
        $pdo = self::postgres();
        $sources = new PostgresSources($pdo);
        $items = new PostgresItems($pdo, new EventRecorder(new PdoOutbox($pdo), 'sync'));
        $clock = new TestClock();
        $channel = 'UC' . str_repeat('a', 22);
        $identity = new MockResponse(json_encode(['items' => [[
            'id' => 'UC' . str_repeat('b', 22), 'snippet' => ['title' => 'Viewer'],
        ]]]));
        $subs = new MockResponse(json_encode(['items' => [['snippet' => [
            'resourceId' => ['channelId' => $channel], 'title' => 'Trail Journal',
        ]]]]));
        $regular = 'regular0001';
        $short = 'vertical001';
        $feed = static fn (string $id): MockResponse => new MockResponse(
            "<feed><entry><id>yt:video:$id</id><published>2026-12-16T07:00:00Z</published>"
            . "<link href=\"https://www.youtube.com/shorts/$id\"/></entry></feed>",
        );
        $playlist = new MockResponse(json_encode(['items' => [[
            'id' => $channel, 'contentDetails' => ['relatedPlaylists' => ['uploads' => 'programmes']],
        ]]]));
        $page = static fn (string $id, ?string $next = null): MockResponse => new MockResponse(json_encode([
            'items' => [['contentDetails' => ['videoId' => $id, 'videoPublishedAt' => '2026-12-16T07:00:00Z']]],
            'nextPageToken' => $next,
        ]));
        $video = static fn (string $id, string $title): array => [
            'id' => $id, 'status' => ['privacyStatus' => 'public'],
            'snippet' => [
                'channelId' => $channel, 'channelTitle' => 'Trail Journal', 'title' => $title,
                'publishedAt' => '2026-12-16T07:00:00Z', 'liveBroadcastContent' => 'none',
            ],
        ];
        $google = new MockHttpClient([
            $identity, $subs,
            clone $identity, clone $subs, $feed($regular), $playlist, $page($regular),
            new MockResponse(json_encode(['items' => [$video($regular, 'First')]])),
            clone $identity, $feed($short), clone $playlist, $page($short, 'older'), $page($regular),
            new MockResponse(json_encode(['items' => [$video($short, 'New'), $video($regular, 'Edit')]])),
            new MockResponse(json_encode(['items' => [[
                'id' => 'UC' . str_repeat('c', 22), 'snippet' => ['title' => 'Other'],
            ]]])),
        ]);
        $tokens = new MockHttpClient([
            new MockResponse('{"accessToken":"one"}'), new MockResponse('{"accessToken":"two"}'),
            new MockResponse('{"accessToken":"three"}'),
        ]);
        $kernel = TestContainer::kernel([
            YouTube::class => new Subscriptions($google, new Connections($tokens, 'service', $clock), $clock),
            ClockInterface::class => $clock, Sources::class => $sources, ListedSources::class => $sources,
            Items::class => $items, ListedItems::class => $items,
        ]);
        $worker = $kernel->container()->get(Fetches::class);
        $ask = static fn (string $query): mixed => Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => str_replace('SOURCE', YouTube::SOURCE_ID, $query),
        ])));
        $enable = 'mutation { updateSyncSource(input:{id:"SOURCE",enabled:true}) { userErrors { code } } }';
        self::assertSame(
            ['data' => ['updateSyncSource' => ['userErrors' => [['code' => 'VERIFY_YOUTUBE']]]]],
            $ask($enable)
        );
        self::assertSame(
            ['data' => ['fetchSyncSource' => ['queued' => true]]],
            $ask('mutation { fetchSyncSource(id:"SOURCE") { queued } }')
        );
        $worker->due(null, youtube: $pdo);
        self::assertSame(1, $sources->find(YouTube::SOURCE_ID)?->state['count'] ?? null);
        self::assertSame(['data' => ['updateSyncSource' => ['userErrors' => []]]], $ask($enable));
        $worker->due(null, youtube: $pdo);
        self::assertSame(1, $items->page(5, null, 'youtube', null)->totalCount);
        self::assertSame([], self::outbox($pdo));
        $clock->pass(7200);
        $worker->due(null, youtube: $pdo);
        self::assertSame(2, $tokens->getRequestsCount());
        self::assertSame(['sync.item.received'], array_column(self::outbox($pdo), 'type'));
        self::assertSame(
            ['data' => ['syncYouTubeUploads' => ['nodes' => [['title' => 'New'], ['title' => 'Edit']]]]],
            $ask('{ syncYouTubeUploads { nodes { title } } }')
        );
        $clock->pass(7200);
        $worker->due(null, youtube: $pdo);
        self::assertFalse($sources->find(YouTube::SOURCE_ID)->enabled);
        self::assertSame(0, $items->page(5, null, 'youtube', null)->totalCount);
    }

    /** @param Closure(): array{Sources&ListedSources, Items&ListedItems} $adapters */
    #[DataProvider('adapters')]
    public function testYouTubePublicationPagingAndReportCutoff(Closure $adapters): void
    {
        [$sources, $items] = $adapters();
        $source = $sources->find(YouTube::SOURCE_ID);
        self::assertNotNull($source);
        self::assertFalse($source->enabled);
        $cutoff = new DateTimeImmutable('2026-10-25T02:30:00+02:00');
        $later = new DateTimeImmutable('2026-10-25T02:30:00+01:00');
        $state = ['sub:a' => 'Studio', 'sub:b' => 'Trail'];
        $upload = static fn (string $id, string $name, string $channel, int $hours, string $quiet): IncomingItem =>
            new IncomingItem('video' . $id, $name, null, $cutoff->modify("-$hours hours"), [
                'channelId' => [$channel], 'baseline' => [$quiet],
            ]);
        $active = $source->fetched($cutoff);
        $items->keepNew($active, new IncomingItems([
            $upload('1', 'A', 'a', 1, 'yes'), $upload('2', 'B', 'b', 3, 'yes'),
        ], $state), $cutoff);
        $again = new IncomingItems([
            $upload('1', 'Edited', 'a', 1, 'no'), $upload('3', 'Late', 'b', 2, 'no'),
        ], $state);
        $items->keepNew($active, $again, $later);
        self::assertSame([], $items->keepNew($active, $again, $later));
        $from = $cutoff->modify('-7 days');
        $page = $items->page(2, null, 'youtube', null, $from);
        self::assertSame(['Edited', 'Late'], self::titles($page->items));
        self::assertTrue($page->hasNextPage);
        self::assertSame(['B'], self::titles($items->page(2, $page->items[1]->id, 'youtube', null, $from)->items));
        self::assertSame(['Late', 'B'], self::titles($items->page(5, null, 'youtube', null, $from, 'b')->items));
        self::assertSame(['Late'], self::titles($items->page(5, null, 'youtube', $cutoff, $from)->items));
        self::assertSame(['Late'], self::titles($items->page(5, null, 'youtube', $later, $from)->items));
        $items->keepNew($active, new IncomingItems([], ['sub:a' => 'Studio']), $later);
        self::assertSame(['Edited'], self::titles($items->page(5, null, 'youtube', null, $from)->items));
        $items->keepNew($active, new IncomingItems([], $state), $later->modify('+29 days'));
        self::assertSame(0, $items->page(5, null, 'youtube', null)->totalCount);
    }

    private static function postgres(): PDO
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
