<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Domain\InvalidSourceName;
use App\Domain\KeepCount;
use App\Domain\SourceName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Unit tests of the value objects' edges: what the features don't spell out character by character. */
final class ValuesTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function names(): iterable
    {
        yield 'a word' => ['telex'];
        yield 'a letter, then digits' => ['hu444'];
        yield 'one letter' => ['a'];
        yield '30 characters' => [str_repeat('a', 30)];
    }

    /** @return iterable<string, array{string}> */
    public static function notNames(): iterable
    {
        yield 'empty' => [''];
        yield 'a digit first' => ['444'];
        yield 'a capital' => ['Telex'];
        yield 'a dash' => ['hu-444'];
        yield 'an underscore' => ['hu_444'];
        yield 'an accented letter' => ['hírek'];
        yield 'a space' => ['te lex'];
        yield 'a newline after it' => ["telex\n"];
        yield '31 characters' => [str_repeat('a', 31)];
    }

    #[DataProvider('names')]
    public function testANameIsKeptAsWritten(string $name): void
    {
        $sourceName = SourceName::from($name);

        self::assertInstanceOf(SourceName::class, $sourceName);
        self::assertSame($name, $sourceName->asString());
    }

    #[DataProvider('notNames')]
    public function testATextThatIsNoNameIsRefused(string $name): void
    {
        self::assertEquals(new InvalidSourceName($name), SourceName::from($name));
    }

    /** @return iterable<string, array{string, string}> */
    public static function urls(): iterable
    {
        yield 'https' => ['https://telex.hu/rss', 'https://telex.hu/rss'];
        yield 'http' => ['http://example.org/feed.xml', 'http://example.org/feed.xml'];
        yield 'capital scheme' => ['HTTPS://telex.hu/rss', 'HTTPS://telex.hu/rss'];
        yield 'spaces around it' => ['  https://telex.hu/rss ', 'https://telex.hu/rss'];
        $youtube = 'https://www.youtube.com/feeds/videos.xml?channel_id=UC1';
        yield 'a query' => [$youtube, $youtube];
    }

    #[DataProvider('urls')]
    public function testAUrlIsKeptTrimmed(string $url, string $kept): void
    {
        $feedUrl = FeedUrl::from($url);

        self::assertInstanceOf(FeedUrl::class, $feedUrl);
        self::assertSame($kept, $feedUrl->asString());
    }

    /** @return iterable<string, array{string}> */
    public static function notUrls(): iterable
    {
        yield 'empty' => [''];
        yield 'no scheme' => ['telex.hu/rss'];
        yield 'ftp' => ['ftp://telex.hu/rss'];
        yield 'a file' => ['file:///etc/passwd'];
        yield 'no host' => ['https:///rss'];
        yield 'a space inside' => ['https://telex.hu/r ss'];
        yield 'too long' => ['https://telex.hu/' . str_repeat('a', 1984)];
    }

    #[DataProvider('notUrls')]
    public function testATextThatIsNoUrlIsRefused(string $url): void
    {
        self::assertInstanceOf(InvalidFeedUrl::class, FeedUrl::from($url));
    }

    public function testAUrlOf2000CharactersIsOne(): void
    {
        self::assertInstanceOf(FeedUrl::class, FeedUrl::from('https://telex.hu/' . str_repeat('a', 1983)));
    }

    public function testAnIntervalIsFiveMinutesToSevenDays(): void
    {
        self::assertInstanceOf(FetchInterval::class, FetchInterval::from(300));
        self::assertInstanceOf(FetchInterval::class, FetchInterval::from(604800));
        self::assertEquals(new InvalidFetchInterval(299), FetchInterval::from(299));
        self::assertEquals(new InvalidFetchInterval(604801), FetchInterval::from(604801));
    }

    public function testAKeepCountIsOneToAThousand(): void
    {
        self::assertInstanceOf(KeepCount::class, KeepCount::from(1));
        self::assertInstanceOf(KeepCount::class, KeepCount::from(1000));
        self::assertEquals(new InvalidKeepCount(0), KeepCount::from(0));
        self::assertEquals(new InvalidKeepCount(1001), KeepCount::from(1001));
    }
}
