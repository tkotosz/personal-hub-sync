<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Infrastructure\Feeds\HttpNCore;
use App\Infrastructure\InMemory\InMemoryNCore;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class NCoreTest extends TestCase
{
    private const string PAGE = 'https://ncore.pro/torrents.php?action=details&id=42';

    public function testReleasesOnlyCarryTheirDetailsPage(): void
    {
        $xml = <<<'XML'
            <rss version="0.91"><channel>
              <item><category>Film (HUN HD)</category><title>Paper.Kites</title>
                <pubDate>Wed, 16 Dec 2026 10:00:00 +0100</pubDate>
                <link>https://ncore.pro/download?key=made-up</link>
                <description>made-up</description>
                <comments>https://ncore.pro/torrents.php?action=details&amp;id=42&amp;key=made-up</comments>
              </item>
              <item><category>e-Book (HUN)</category><title>Book</title></item>
              <item><category>Sorozat (ENG)</category><title>Night.Crossing.S01</title>
                <source url="https://ncore.pro/torrents.php?action=details&amp;id=21">Site</source>
              </item>
            </channel></rss>
            XML;
        $second = 'https://ncore.pro/torrents.php?action=details&id=21';
        $expected = new IncomingItems([
            new IncomingItem(self::PAGE, 'Paper.Kites', self::PAGE, new DateTimeImmutable('2026-12-16T09:00:00Z'), [
                'category' => ['Film (HUN HD)'],
            ]),
            new IncomingItem($second, 'Night.Crossing.S01', $second, null, ['category' => ['Sorozat (ENG)']]),
        ]);
        $memory = new InMemoryNCore();
        $memory->answer = $expected;
        foreach ([$memory, self::reader(new MockResponse($xml))] as $reader) {
            self::assertEquals($expected, $reader->latest());
        }
    }

    public function testWithoutAPasskeyTheOwnerIsToldAndTheSiteIsNotAsked(): void
    {
        $connections = new MockHttpClient(new MockResponse('{"kind":"fields","fields":{"passkey":" "}}'));
        $feed = new MockHttpClient();
        $reader = new HttpNCore($feed, new Connections($connections, 'token', new TestClock(), 'http://connections'));
        $problem = $reader->latest();

        self::assertInstanceOf(FetchProblem::class, $problem);
        self::assertTrue($problem->ownerMustAct);
        self::assertSame(0, $feed->getRequestsCount());
    }

    public function testNoDownloadFallbackOrSecretsInProblems(): void
    {
        $responses = [
            new MockResponse('<rss><channel><item><category>Film</category><title>Film</title>'
                . '<link>https://ncore.pro/?key=made-up</link></item></channel></rss>'),
            new MockResponse('<rss><channel><item><category>Film</category><title>made-up</title>'
                . '<comments>https://ncore.pro/torrents.php?action=details&amp;id=42</comments>'
                . '</item></channel></rss>'),
            new MockResponse('<html>made-up</html>'),
            new MockResponse('', ['error' => 'HTTP failure at ?key=made-up']),
            new MockResponse('', ['http_code' => 403]),
            new MockResponse('', ['http_code' => 302]),
        ];
        foreach ($responses as $response) {
            $problem = self::reader($response)->latest();
            self::assertInstanceOf(FetchProblem::class, $problem);
            self::assertStringNotContainsString('made-up', $problem->message . $problem->whatToDo);
        }
    }

    private static function reader(MockResponse $response): HttpNCore
    {
        $connections = new MockHttpClient(new MockResponse('{"kind":"fields","fields":{"passkey":"made-up"}}'));
        $feed = new MockHttpClient(static function (string $method, string $url, array $options) use ($response) {
            self::assertSame('https://ncore.pro/rss.php?key=made-up', $url);
            self::assertSame(0, $options['max_redirects']);

            return $response;
        });

        return new HttpNCore($feed, new Connections($connections, 'token', new TestClock(), 'http://connections'));
    }
}
