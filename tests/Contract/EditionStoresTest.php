<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Edition\Arrivals;
use App\Domain\Edition\Article;
use App\Domain\Edition\Choice;
use App\Domain\Edition\Edition;
use App\Domain\Edition\Editions;
use App\Domain\Edition\Headline;
use App\Domain\Edition\Meaning;
use App\Domain\Edition\Paper;
use App\Domain\Edition\Section;
use App\Domain\Edition\Story;
use App\Domain\Edition\Topic;
use App\Domain\Edition\Video;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use App\Domain\Items;
use App\Domain\KeepCount;
use App\Domain\Source;
use App\Domain\SourceName;
use App\Domain\Sources;
use App\Domain\YouTube;
use App\Infrastructure\InMemory\InMemoryArrivals;
use App\Infrastructure\InMemory\InMemoryEditions;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemorySources;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresArrivals;
use App\Infrastructure\Postgres\PostgresEditions;
use App\Infrastructure\Postgres\PostgresItems;
use App\Infrastructure\Postgres\PostgresSources;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

use function Safe\json_decode;

/**
 * A contract test: what an edition is made of and the editions kept, in memory and in PostgreSQL (when
 * `TEST_DATABASE_URL` is set, in a schema of its own).
 *
 * @phpstan-type Stores array{Sources, Items, Arrivals}
 */
final class EditionStoresTest extends TestCase
{
    private static ?PDO $pdo = null;

    protected function tearDown(): void
    {
        self::$pdo?->exec('DROP SCHEMA IF EXISTS editions_test CASCADE');
        self::$pdo = null;
    }

    /** @return iterable<string, array{Closure(): Stores}> */
    public static function arrivals(): iterable
    {
        yield 'in memory' => [static function (): array {
            $items = new InMemoryItems();
            $sources = new InMemorySources($items);
            $sources->addCoded(new DateTimeImmutable('2026-12-19T08:00:00Z'));

            return [$sources, $items, new InMemoryArrivals($sources, $items)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::postgres();

            return [new PostgresSources($pdo), new PostgresItems($pdo, self::events($pdo)), new PostgresArrivals($pdo)];
        }];
    }

    /** @return iterable<string, array{Closure(): Editions}> */
    public static function editions(): iterable
    {
        yield 'in memory' => [static fn (): Editions => new InMemoryEditions()];
        yield 'PostgreSQL' => [static function (): Editions {
            $pdo = self::postgres();

            return new PostgresEditions($pdo, self::events($pdo));
        }];
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('arrivals')]
    public function testTheArticlesOfFeedsWithATopicWithTheirMeaning(Closure $adapter): void
    {
        [$sources, $items, $arrivals] = $adapter();
        $north = self::feed($sources, 'north', Topic::Hungary);
        $shop = self::feed($sources, 'shop', Topic::None);
        $from = new DateTimeImmutable('2026-12-20T07:00:00Z');
        $until = new DateTimeImmutable('2026-12-21T07:00:00Z');
        $items->keepNew($north, self::items('Too early'), $from->modify('-1 minute'));
        $items->keepNew($north, self::items('Snow'), $from);
        $items->keepNew($shop, self::items('A lamp'), $from);
        $items->keepNew($north, self::items('Too late'), $until);

        $waiting = $arrivals->withoutMeaning($from, 10);
        self::assertSame(['Snow. About Snow', 'Too late. About Too late'], array_values($waiting));
        self::assertCount(1, $arrivals->withoutMeaning($from, 1));

        $meaning = new Meaning('example-1', [0.5, -0.25]);
        $arrivals->giveMeaning([
            (string) array_key_first($waiting) => $meaning,
            '01a27107-0000-7000-8000-000000000000' => $meaning,
        ]);
        self::assertSame(['Too late. About Too late'], array_values($arrivals->withoutMeaning($from, 10)));
        self::assertEquals([new Article(
            'north',
            Topic::Hungary,
            'Snow',
            'About Snow',
            'https://news.example/Snow',
            new DateTimeImmutable('2026-12-20T06:00:00Z'),
            $from,
            ['Weather'],
            $meaning,
        )], $arrivals->articles($from, $until));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('arrivals')]
    public function testTheNewVideosWithHowOftenTheirChannelUploads(Closure $adapter): void
    {
        [$sources, $items, $arrivals] = $adapter();
        $youtube = $sources->find(YouTube::SOURCE_ID);
        self::assertNotNull($youtube);
        $at = new DateTimeImmutable('2026-12-20T10:00:00Z');
        $video = static fn (string $id, string $baseline): IncomingItem => new IncomingItem(
            "made-up-$id",
            "Video $id",
            "https://www.youtube.com/watch?v=made-up-$id",
            $at,
            ['channelId' => ['UC1'], 'channel' => ['Example Ride'], 'baseline' => [$baseline]],
        );
        $items->keepNew($youtube, new IncomingItems(
            [$video('002', 'no'), $video('001', 'yes')],
            ['sub:UC1' => 'Example Ride'],
        ), $at);

        self::assertEquals([
            new Video('UC1', 'Example Ride', 'Video 002', 'https://www.youtube.com/watch?v=made-up-002', $at, 2),
        ], $arrivals->videos($at, $at->modify('+1 day')));
        self::assertSame([], $arrivals->videos($at->modify('+1 minute'), $at->modify('+1 day')));
    }

    /** @param Closure(): Editions $adapter */
    #[DataProvider('editions')]
    public function testEditionsAreKeptAsMadeOnceForADay(Closure $adapter): void
    {
        $editions = $adapter();
        self::assertNull($editions->find(null));
        self::assertSame([], $editions->days(10));

        $first = self::edition('2026-12-20', 'Snow', 'Rain');
        $editions->keep($first, true);
        $editions->keep(self::edition('2026-12-21', 'Wind'), false);
        $editions->keep(self::edition('2026-12-20', 'Another'), true);

        self::assertTrue($editions->has('2026-12-20'));
        self::assertFalse($editions->has('2026-12-19'));
        self::assertNull($editions->find('2026-12-19'));
        self::assertSame('2026-12-21', $editions->find(null)?->day);
        self::assertSame(['2026-12-21', '2026-12-20'], $editions->days(10));
        self::assertSame(['2026-12-21'], $editions->days(1));
        $kept = $editions->find('2026-12-20');
        self::assertNotNull($kept);
        self::assertEquals($first->madeAt, $kept->madeAt);
        self::assertEquals($first->found, $kept->found);
        self::assertEquals(
            $first->headlines,
            array_map(static fn (Story $story): Headline => $story->headline, $kept->stories),
        );
    }

    /** @param Closure(): Editions $adapter */
    #[DataProvider('editions')]
    public function testWhatTheOwnerDidWithAStoryIsKept(Closure $adapter): void
    {
        $editions = $adapter();
        $editions->keep(self::edition('2026-12-20', 'Snow', 'Rain'), false);
        $editions->keep(self::edition('2026-12-21', 'Wind'), false);
        $ids = [];
        foreach ($editions->days(10) as $day) {
            foreach ($editions->find($day)->stories ?? [] as $story) {
                self::assertNull($story->choice);
                $ids[$story->headline->title] = $story->id;
            }
        }
        $at = new DateTimeImmutable('2026-12-21T08:00:00Z');
        self::assertNull($editions->choose('01a27107-0000-7000-8000-000000000000', Choice::Saved, $at));
        self::assertNull($editions->choose('not an id', Choice::Saved, $at));

        $editions->choose($ids['Wind'], Choice::Saved, $at);
        $saved = $editions->choose($ids['Snow'], Choice::Saved, $at->modify('+1 second'));
        $editions->choose($ids['Rain'], Choice::Passed, $at);
        self::assertSame(['2026-12-20', 'Snow', Choice::Saved], [
            $saved?->day, $saved?->headline->title, $saved?->choice,
        ]);
        self::assertSame(['Snow', 'Wind'], self::savedTitles($editions));

        $editions->choose($ids['Snow'], Choice::Read, $at->modify('+2 seconds'));
        self::assertNull($editions->choose($ids['Wind'], null, $at->modify('+3 seconds'))?->choice);
        self::assertSame([], self::savedTitles($editions));
    }

    public function testTheNotifierIsAskedOnceForAnEdition(): void
    {
        $pdo = self::postgres();
        $editions = new PostgresEditions($pdo, self::events($pdo));
        $editions->keep(self::edition('2026-12-20', 'Snow', 'Rain'), true);
        $editions->keep(self::edition('2026-12-20', 'Snow'), true);
        $editions->keep(self::edition('2026-12-21', 'Wind'), false);

        $query = $pdo->prepare('SELECT event FROM outbox');
        $query->execute();
        $events = $query->fetchAll(PDO::FETCH_COLUMN);
        self::assertCount(1, $events);
        $event = json_decode(is_string($events[0]) ? $events[0] : '', true);
        self::assertIsArray($event);
        self::assertSame('sync.notification.requested', $event['type']);
        self::assertSame([
            'dedupeKey' => 'daybreak:2026-12-20',
            'title' => 'Daybreak: 2 stories this morning',
            'text' => 'Snow · Rain',
            'link' => '/morning',
            'group' => 'daybreak',
            'urgency' => 'normal',
        ], $event['data']);
    }

    /**
     * @return list<string>
     * @phpstan-impure
     */
    private static function savedTitles(Editions $editions): array
    {
        return array_map(static fn (Story $story): string => $story->headline->title, $editions->saved());
    }

    private static function edition(string $day, string ...$titles): Edition
    {
        return new Edition($day, new DateTimeImmutable("{$day}T07:01:00Z"), array_values(array_map(
            static fn (string $title): Headline => new Headline(
                Section::Hungary,
                $title,
                "About $title",
                'north',
                $title === 'Rain' ? null : "https://news.example/$title",
                $title === 'Rain' ? null : new DateTimeImmutable("{$day}T06:00:00.5Z"),
                $title === 'Rain' ? [] : [new Paper('south', "$title too", 'https://south.example/1')],
            ),
            $titles,
        )), ['hungary' => 9, 'videos' => 2]);
    }

    private static function feed(Sources $sources, string $name, Topic $topic): Source
    {
        $sourceName = SourceName::from($name);
        $url = FeedUrl::from("https://$name.example/rss");
        $interval = FetchInterval::from(1800);
        $keep = KeepCount::from(200);
        self::assertInstanceOf(SourceName::class, $sourceName);
        self::assertInstanceOf(FeedUrl::class, $url);
        self::assertInstanceOf(FetchInterval::class, $interval);
        self::assertInstanceOf(KeepCount::class, $keep);
        $at = new DateTimeImmutable('2026-12-19T08:00:00Z');
        $source = $sources->addFeed($sourceName, $url, ItemLink::Link, $interval, $keep, $at, $topic);
        self::assertSame($topic, $sources->find($source->id)?->topic);

        return $source;
    }

    /** @param non-empty-string $title */
    private static function items(string $title): IncomingItems
    {
        return new IncomingItems([new IncomingItem(
            $title,
            $title,
            'https://news.example/' . rawurlencode($title),
            new DateTimeImmutable('2026-12-20T06:00:00Z'),
            ['summary' => ["About $title"], 'category' => ['Weather']],
        )]);
    }

    private static function events(PDO $pdo): EventRecorder
    {
        return new EventRecorder(new PdoOutbox($pdo), 'sync');
    }

    private static function postgres(): PDO
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS editions_test CASCADE; CREATE SCHEMA editions_test;'
            . ' SET search_path TO editions_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
