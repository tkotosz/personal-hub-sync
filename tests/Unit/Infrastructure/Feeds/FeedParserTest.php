<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Feeds;

use App\Domain\IncomingItem;
use App\Domain\ItemLink;
use App\Infrastructure\Feeds\FeedParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** Unit tests of the parser: the three kinds of feed, made-up ones, and what it makes of their items. */
final class FeedParserTest extends TestCase
{
    public function testAnRss2FeedGivesItsItemsAsListed(): void
    {
        $items = self::parse(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/">
              <channel>
                <title>Hírek</title>
                <item>
                  <title>Második &amp; cikk</title>
                  <link>https://news.example/2</link>
                  <guid isPermaLink="false">news-2</guid>
                  <pubDate>Wed, 16 Dec 2026 09:15:00 +0100</pubDate>
                  <dc:creator>Kiss Anna</dc:creator>
                  <category>Belföld</category>
                  <category>Gazdaság</category>
                  <description><![CDATA[<p>Az <b>első</b> bekezdés.</p>]]></description>
                </item>
                <item>
                  <title>Első cikk</title>
                  <link>https://news.example/1</link>
                </item>
              </channel>
            </rss>
            XML);

        self::assertCount(2, $items);
        self::assertEquals(new IncomingItem(
            'news-2',
            'Második & cikk',
            'https://news.example/2',
            new DateTimeImmutable('2026-12-16T08:15:00Z'),
            ['author' => ['Kiss Anna'], 'category' => ['Belföld', 'Gazdaság'], 'summary' => ['Az első bekezdés.']],
        ), $items[0]);
        self::assertSame('https://news.example/1', $items[1]->sourceItemId, 'no guid: the link is the id');
        self::assertNull($items[1]->publishedAt);
        self::assertSame([], $items[1]->fields);
    }

    public function testAnAtomFeedGivesItsEntries(): void
    {
        $items = self::parse(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://www.youtube.com/xml/schemas/2015">
              <title>A channel</title>
              <entry>
                <id>yt:video:abc123</id>
                <title>A video</title>
                <link rel="alternate" href="https://www.youtube.com/watch?v=abc123"/>
                <link rel="self" href="https://example.org/self"/>
                <author><name>The Channel</name></author>
                <published>2026-12-15T18:00:00+00:00</published>
                <updated>2026-12-16T07:00:00+00:00</updated>
                <category term="music" label="Music"/>
                <summary type="html">&lt;p&gt;What it is about&lt;/p&gt;</summary>
              </entry>
            </feed>
            XML);

        self::assertEquals([new IncomingItem(
            'yt:video:abc123',
            'A video',
            'https://www.youtube.com/watch?v=abc123',
            new DateTimeImmutable('2026-12-15T18:00:00Z'),
            ['author' => ['The Channel'], 'category' => ['Music'], 'summary' => ['What it is about']],
        )], $items);
    }

    public function testAnRss1FeedGivesItsItems(): void
    {
        $items = self::parse(<<<'XML'
            <?xml version="1.0"?>
            <rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns="http://purl.org/rss/1.0/"
                xmlns:dc="http://purl.org/dc/elements/1.1/">
              <channel rdf:about="https://news.example/"><title>News</title></channel>
              <item rdf:about="https://news.example/a">
                <title>An article</title>
                <link>https://news.example/a</link>
                <dc:date>2026-12-16T06:30:00Z</dc:date>
              </item>
            </rdf:RDF>
            XML);

        self::assertCount(1, $items);
        self::assertSame('https://news.example/a', $items[0]->sourceItemId);
        self::assertSame('An article', $items[0]->title);
        self::assertEquals(new DateTimeImmutable('2026-12-16T06:30:00Z'), $items[0]->publishedAt);
    }

    public function testATorrentSitesItemTakesItsPageFromItsGuidWhenAsked(): void
    {
        $xml = <<<'XML'
            <rss xmlns:nyaa="https://nyaa.si/xmlns/nyaa" version="2.0"><channel><item>
              <title>[SubsPlease] A Show - 01 (1080p) [ABCD1234].mkv</title>
              <link>https://torrents.example/download/1.torrent</link>
              <guid isPermaLink="true">https://torrents.example/view/1</guid>
              <nyaa:category>Anime - English-translated</nyaa:category>
            </item></channel></rss>
            XML;

        $byGuid = self::parse($xml, ItemLink::Guid)[0];
        self::assertSame('https://torrents.example/view/1', $byGuid->url);
        self::assertSame('https://torrents.example/view/1', $byGuid->sourceItemId);
        self::assertSame(['category' => ['Anime - English-translated']], $byGuid->fields);
        self::assertSame('https://torrents.example/download/1.torrent', self::parse($xml)[0]->url);
    }

    public function testAGuidThatIsNoWebAddressFallsBackToTheLink(): void
    {
        $items = self::parse(
            '<rss><channel><item><guid>news-1</guid><link>https://news.example/1</link></item></channel></rss>',
            ItemLink::Guid,
        );

        self::assertSame('https://news.example/1', $items[0]->url);
    }

    public function testAnItemWithNeitherIdNorLinkGetsAHashOfItsTitleAndDate(): void
    {
        $items = self::parse('<rss><channel><item><title>Only a title</title></item></channel></rss>');

        self::assertSame('sha1:' . sha1('Only a title|'), $items[0]->sourceItemId);
        self::assertNull($items[0]->url);
    }

    public function testAnIdTooLongIsHashed(): void
    {
        $long = str_repeat('x', 501);
        $items = self::parse("<rss><channel><item><guid>$long</guid></item></channel></rss>");

        self::assertSame('sha1:' . sha1($long), $items[0]->sourceItemId);
    }

    public function testALinkThatIsNoWebAddressIsLeftOut(): void
    {
        $items = self::parse(
            '<rss><channel><item><guid>1</guid><link>javascript:alert(1)</link></item></channel></rss>',
        );

        self::assertNull($items[0]->url);
    }

    public function testASummaryIsCutAt500Characters(): void
    {
        $text = str_repeat('á', 600);
        $items = self::parse(
            "<rss><channel><item><guid>1</guid><description>$text</description></item></channel></rss>",
        );

        $summary = $items[0]->fields['summary'][0] ?? '';
        self::assertSame(500, mb_strlen($summary));
        self::assertStringEndsWith('…', $summary);
    }

    public function testAtMost500ItemsAreTaken(): void
    {
        $xml = '<rss><channel>' . str_repeat('<item><title>x</title></item>', 501) . '</channel></rss>';

        self::assertCount(500, self::parse($xml));
    }

    /** @return iterable<string, array{string}> */
    public static function notFeeds(): iterable
    {
        yield 'empty' => [''];
        yield 'a page' => ['<!DOCTYPE html><html><body><p>Hello</p></body></html>'];
        yield 'JSON' => ['{"items": []}'];
        yield 'broken XML' => ['<rss><channel><item></channel>'];
        yield 'another XML' => ['<sitemap><url/></sitemap>'];
    }

    #[DataProvider('notFeeds')]
    public function testATextThatIsNoFeedGivesNothing(string $text): void
    {
        self::assertNull(new FeedParser()->parse($text, ItemLink::Link));
    }

    public function testAnEmptyFeedGivesNoItems(): void
    {
        self::assertSame([], self::parse('<rss><channel><title>Quiet</title></channel></rss>'));
    }

    public function testNoEntityIsLoadedFromOutside(): void
    {
        $items = self::parse(<<<'XML'
            <?xml version="1.0"?>
            <!DOCTYPE rss [<!ENTITY secret SYSTEM "file:///etc/hostname">]>
            <rss><channel><item><guid>1</guid><title>&secret;</title></item></channel></rss>
            XML);

        self::assertSame('', $items[0]->title);
    }

    /** @return list<IncomingItem> */
    private static function parse(string $xml, ItemLink $itemLink = ItemLink::Link): array
    {
        $parsed = new FeedParser()->parse($xml, $itemLink);
        self::assertNotNull($parsed, 'the text is a feed');

        return $parsed->items;
    }
}
