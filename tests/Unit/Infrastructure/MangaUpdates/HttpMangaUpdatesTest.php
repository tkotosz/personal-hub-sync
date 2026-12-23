<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\MangaUpdates;

use App\Domain\FetchProblem;
use App\Domain\MangaRelease;
use App\Domain\MangaSeries;
use App\Infrastructure\MangaUpdates\HttpMangaUpdates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Unit tests of the MangaUpdates client on a stand-in HTTP client (made-up manga in the shape of its answers). */
final class HttpMangaUpdatesTest extends TestCase
{
    /** @var list<array{string, string, array<mixed>}> the requests: method, URL, options */
    private array $requests = [];
    private int $waited = 0;

    public function testASearchGivesTheSeriesFound(): void
    {
        $url = 'https://www.mangaupdates.com/series/abc/iron-garden';
        $found = $this->client(new MockResponse(json_encode(['results' => [
            ['hit_title' => 'The Smith&#039;s Garden', 'record' => [
                'series_id' => 101, 'title' => 'Iron Garden', 'type' => 'Manhwa', 'year' => '2022', 'url' => $url,
            ]],
            ['record' => ['series_id' => 102, 'title' => 'Iron Garden (Novel)', 'type' => 'Novel', 'year' => '',
                'url' => $url]],
            ['record' => ['series_id' => 103, 'title' => 'Elsewhere', 'url' => 'javascript:alert(1)']],
            ['record' => ['title' => 'No number', 'url' => $url]],
            'nothing',
        ]])))->search('Iron Garden');

        self::assertEquals([
            new MangaSeries(101, 'Iron Garden', "The Smith's Garden", 'Manhwa', 2022, $url),
            new MangaSeries(102, 'Iron Garden (Novel)', 'Iron Garden (Novel)', 'Novel', null, $url),
        ], $found);
        [$method, $asked, $options] = $this->requests[0];
        self::assertSame(['POST', 'https://api.mangaupdates.com/v1/series/search'], [$method, $asked]);
        self::assertSame('{"search":"Iron Garden"}', $options['body'] ?? null);
        self::assertStringContainsString(
            'User-Agent: personal-hub-sync/1.0 (+https:',
            stripslashes(json_encode($options['headers'] ?? [])),
        );
        self::assertSame(1, $this->waited, 'a second passes before each request');
    }

    public function testTheReleasesOfASeriesAreRead(): void
    {
        $releases = $this->client(new MockResponse(json_encode(['results' => [
            ['record' => ['id' => 9, 'chapter' => '53b', 'groups' => [['name' => 'Example Scans'], ['name' => '']],
                'time_added' => ['as_rfc3339' => '2026-12-22T15:27:22-08:00']]],
            ['record' => ['id' => 8, 'chapter' => null, 'groups' => null,
                'time_added' => ['as_rfc3339' => '2026-12-21T15:27:22-08:00']]],
            ['record' => ['id' => 7, 'chapter' => '52', 'time_added' => ['as_rfc3339' => 'some day']]],
        ]])))->releases(101);

        self::assertEquals([
            new MangaRelease(9, '53b', ['Example Scans'], new DateTimeImmutable('2026-12-22T15:27:22-08:00')),
            new MangaRelease(8, '', [], new DateTimeImmutable('2026-12-21T15:27:22-08:00')),
        ], $releases);
        self::assertSame(
            '{"search":"101","search_type":"series","orderby":"date"}',
            $this->requests[0][2]['body'] ?? null,
        );
    }

    /** @return iterable<string, array{MockResponse, string}> */
    public static function failures(): iterable
    {
        yield 'too many requests' => [
            new MockResponse('', ['http_code' => 429]),
            'MangaUpdates answered HTTP 429',
        ];
        yield 'no JSON' => [new MockResponse('<html>'), 'MangaUpdates did not answer'];
        yield 'no results' => [new MockResponse('{}'), 'MangaUpdates gave an answer without results'];
        yield 'no answer' => [
            new MockResponse([new TransportException('refused')]),
            'MangaUpdates did not answer',
        ];
    }

    #[DataProvider('failures')]
    public function testWhatGoesWrongIsAProblem(MockResponse $response, string $message): void
    {
        $problem = $this->client($response)->releases(101);

        self::assertInstanceOf(FetchProblem::class, $problem);
        self::assertSame($message, $problem->message);
    }

    private function client(MockResponse $response): HttpMangaUpdates
    {
        return new HttpMangaUpdates(
            new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
                $this->requests[] = [$method, $url, $options];

                return $response;
            }),
            function (int $seconds): void {
                $this->waited += $seconds;
            },
        );
    }
}
