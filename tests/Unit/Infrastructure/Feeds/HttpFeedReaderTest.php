<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Feeds;

use App\Domain\FeedUrl;
use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use App\Infrastructure\Feeds\FeedParser;
use App\Infrastructure\Feeds\HttpFeedReader;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Unit tests of the reader over HTTP: what each answer of a site becomes, on a stand-in client. */
final class HttpFeedReaderTest extends TestCase
{
    public function testAFeedIsReadAndParsed(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests) {
            $requests[] = [$method, $url];

            return new MockResponse('<rss><channel><item><guid>1</guid><title>A</title></item></channel></rss>');
        });

        $read = new HttpFeedReader($client, new FeedParser())->read(self::url(), ItemLink::Link);

        self::assertInstanceOf(IncomingItems::class, $read);
        self::assertSame('A', $read->items[0]->title);
        self::assertSame([['GET', 'https://news.example/rss']], $requests);
    }

    public function testAFeedGoneIsAProblemToChangeTheUrl(): void
    {
        $read = self::reading(new MockResponse('', ['http_code' => 404]));

        self::assertEquals(new FetchProblem(
            'The feed is not at this address any more (HTTP 404)',
            "Find the site's feed URL and change the source's URL.",
        ), $read);
    }

    public function testARefusalIsAProblem(): void
    {
        $read = self::reading(new MockResponse('', ['http_code' => 403]));

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertSame('The site refused the feed reader (HTTP 403)', $read->message);
    }

    public function testAServerErrorIsAProblemThatPasses(): void
    {
        $read = self::reading(new MockResponse('', ['http_code' => 503]));

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertSame('The site answered HTTP 503', $read->message);
    }

    public function testASiteThatDoesNotAnswerIsAProblem(): void
    {
        $read = self::reading(new MockResponse([new TransportException('Could not resolve host')]));

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertStringStartsWith('The site did not answer', $read->message);
    }

    public function testAPageThatIsNoFeedIsAProblem(): void
    {
        $read = self::reading(new MockResponse('<html><body>Hello</body></html>'));

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertSame('The address gave no RSS or Atom feed', $read->message);
    }

    public function testAFeedLargerThanTheLimitIsAProblem(): void
    {
        $chunk = str_repeat('x', 1_000_000);
        $read = self::reading(new MockResponse(array_fill(0, 6, $chunk)));

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertSame('The feed is larger than 5 MB', $read->message);
    }

    private static function reading(MockResponse $response): IncomingItems|FetchProblem
    {
        return new HttpFeedReader(new MockHttpClient($response), new FeedParser())->read(self::url(), ItemLink::Link);
    }

    private static function url(): FeedUrl
    {
        $url = FeedUrl::from('https://news.example/rss');

        return $url instanceof FeedUrl ? $url : throw new LogicException('no URL');
    }
}
