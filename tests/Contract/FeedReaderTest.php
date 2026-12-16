<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\FeedReader;
use App\Domain\FeedUrl;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use App\Infrastructure\Feeds\FeedParser;
use App\Infrastructure\Feeds\HttpFeedReader;
use App\Infrastructure\InMemory\InMemoryFeeds;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A contract test: the same cases for the feeds in memory the application tests use and the reader
 * over HTTP the service runs on (on a stand-in client, the site's answers made up).
 */
final class FeedReaderTest extends TestCase
{
    private const string FEED = 'https://news.example/rss';
    private const string GONE = 'https://news.example/gone';

    /** @return iterable<string, array{Closure(): FeedReader}> */
    public static function readers(): iterable
    {
        yield 'in memory' => [static function (): FeedReader {
            $feeds = new InMemoryFeeds();
            $feeds->give(self::FEED, new IncomingItems([
                new IncomingItem('2', 'B', null, null),
                new IncomingItem('1', 'A', null, null),
            ]));

            return $feeds;
        }];
        yield 'over HTTP' => [static fn (): FeedReader => new HttpFeedReader(
            new MockHttpClient(static fn (string $method, string $url): MockResponse => $url === self::FEED
                ? new MockResponse(
                    '<rss><channel><item><guid>2</guid><title>B</title></item>'
                    . '<item><guid>1</guid><title>A</title></item></channel></rss>',
                )
                : new MockResponse('', ['http_code' => 404])),
            new FeedParser(),
        )];
    }

    /** @param Closure(): FeedReader $reader */
    #[DataProvider('readers')]
    public function testAFeedGivesItsItemsAsItListsThem(Closure $reader): void
    {
        $read = $reader()->read(self::url(self::FEED), ItemLink::Link);

        self::assertInstanceOf(IncomingItems::class, $read);
        self::assertSame(['B', 'A'], array_map(static fn (IncomingItem $item): string => $item->title, $read->items));
        self::assertSame(
            ['2', '1'],
            array_map(static fn (IncomingItem $item): string => $item->sourceItemId, $read->items),
        );
    }

    /** @param Closure(): FeedReader $reader */
    #[DataProvider('readers')]
    public function testAFeedGoneIsAProblem(Closure $reader): void
    {
        self::assertEquals(new FetchProblem(
            'The feed is not at this address any more (HTTP 404)',
            "Find the site's feed URL and change the source's URL.",
        ), $reader()->read(self::url(self::GONE), ItemLink::Link));
    }

    private static function url(string $url): FeedUrl
    {
        $feedUrl = FeedUrl::from($url);

        return $feedUrl instanceof FeedUrl ? $feedUrl : throw new LogicException("$url is no URL");
    }
}
